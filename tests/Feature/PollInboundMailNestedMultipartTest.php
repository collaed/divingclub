<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\PollInboundMail;
use ReflectionMethod;
use Tests\TestCase;

/**
 * A real forward through a personal alias ("bordereaux, suite", 10 PDF
 * attachments) came through garbled and missing every attachment on
 * 2026-12-17 — the raw message was multipart/mixed wrapping a
 * multipart/alternative text+html body, one level of nesting deeper than
 * parseRawBody()/getImapBody() handled. These tests reproduce that exact
 * shape synthetically (dummy content, not the real financial document).
 */
class PollInboundMailNestedMultipartTest extends TestCase
{
    private const RAW = <<<'EML'
        From: sender@external.test
        To: sas.mafalda@prod.clubcep.eu
        Subject: bordereaux, suite
        Content-Type: multipart/mixed; boundary="OUTER123"

        --OUTER123
        Content-Type: multipart/alternative; boundary="INNER456"

        --INNER456
        Content-Type: text/plain; charset="UTF-8"
        Content-Transfer-Encoding: quoted-printable

        Montant: 10 =E2=82=AC

        --INNER456
        Content-Type: text/html; charset="UTF-8"
        Content-Transfer-Encoding: quoted-printable

        <p>Montant: 10 =E2=82=AC</p>

        --INNER456--
        --OUTER123
        Content-Type: application/pdf; name="report.pdf"
        Content-Disposition: attachment; filename="report.pdf"
        Content-Transfer-Encoding: base64

        UERGLUNPTlRFTlQtQQ==

        --OUTER123
        Content-Type: application/pdf; name="invoice.pdf"
        Content-Disposition: attachment; filename="invoice.pdf"
        Content-Transfer-Encoding: base64

        UERGLUNPTlRFTlQtQg==

        --OUTER123--
        EML;

    private function parseRawBody(string $raw): string
    {
        $method = new ReflectionMethod(PollInboundMail::class, 'parseRawBody');

        return $method->invoke(new PollInboundMail, $raw);
    }

    /** @return array<int, array{filename: string, mime: string, content: string}> */
    private function extractAttachments(string $raw): array
    {
        $method = new ReflectionMethod(PollInboundMail::class, 'extractAttachments');

        return $method->invoke(new PollInboundMail, $raw);
    }

    public function test_body_descends_into_nested_multipart_alternative_and_decodes_it(): void
    {
        $body = $this->parseRawBody(self::RAW);

        $this->assertSame('<p>Montant: 10 €</p>', trim($body));
    }

    public function test_body_does_not_contain_leftover_boundary_markers(): void
    {
        $body = $this->parseRawBody(self::RAW);

        $this->assertStringNotContainsString('INNER456', $body);
        $this->assertStringNotContainsString('OUTER123', $body);
        $this->assertStringNotContainsString('Content-Type', $body);
    }

    public function test_attachments_sibling_to_a_nested_multipart_alternative_are_still_found(): void
    {
        $attachments = $this->extractAttachments(self::RAW);

        $this->assertCount(2, $attachments);
        $this->assertSame('report.pdf', $attachments[0]['filename']);
        $this->assertSame('PDF-CONTENT-A', $attachments[0]['content']);
        $this->assertSame('invoice.pdf', $attachments[1]['filename']);
        $this->assertSame('PDF-CONTENT-B', $attachments[1]['content']);
    }

    public function test_a_simple_single_level_multipart_message_is_unaffected(): void
    {
        $raw = <<<'EML'
            From: sender@external.test
            To: bureau@prod.clubcep.eu
            Subject: Simple
            Content-Type: multipart/alternative; boundary="SIMPLE1"

            --SIMPLE1
            Content-Type: text/plain; charset="UTF-8"

            Hello

            --SIMPLE1
            Content-Type: text/html; charset="UTF-8"

            <p>Hello</p>

            --SIMPLE1--
            EML;

        $this->assertSame('<p>Hello</p>', trim($this->parseRawBody($raw)));
    }
}

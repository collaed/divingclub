/**
 * FFESSM "Federation Key" QR scanner (profile renewal tab).
 *
 * Prefers the native BarcodeDetector API where available (Chrome/Edge/
 * Android); falls back to jsQR (pure JS, decodes a canvas snapshot of the
 * video frame) everywhere else, notably Safari/iOS and Firefox, which don't
 * implement BarcodeDetector at all.
 *
 * Globals (startQrScan/stopQrScan/toggleQrTorch) are kept, rather than
 * event-delegated, because the renewal tab can render one scanner per
 * licence and the existing Blade markup already calls these by id inline.
 */
import jsQR from 'jsqr';

let activeStream = null;
let activeTimer = null;
let torchTrack = null;
let torchOn = false;

function label(panel, key, fallback) {
    return panel?.dataset[key] || fallback;
}

function setStatus(licId, text, cls) {
    const el = document.getElementById('qr-status-' + licId);
    if (!el) {
        return;
    }
    el.textContent = text;
    el.className = 'small mt-1 ' + (cls || 'text-muted');
}

/** Pulls the FFESSM key out of whatever the QR actually encodes — a bare key, or a link containing one. */
function extractKey(raw) {
    let m = raw.match(/[?&]id=\d+_([A-Z0-9]{4,8})/i);
    if (m) {
        return m[1].toUpperCase();
    }
    m = raw.match(/key=([A-Z0-9]{4,8})/i);
    if (m) {
        return m[1].toUpperCase();
    }
    if (/^[A-Z0-9]{4,8}$/i.test(raw)) {
        return raw.toUpperCase();
    }

    return null;
}

window.startQrScan = async function (licId) {
    const panel = document.getElementById('qr-scanner-' + licId);
    const video = document.getElementById('qr-video-' + licId);
    const torchBtn = document.getElementById('qr-torch-' + licId);
    if (!panel || !video) {
        return;
    }

    if (!navigator.mediaDevices?.getUserMedia) {
        window.showToast?.(label(panel, 'labelUnsupported', 'QR scanning is not supported in this browser.'), 'warning');

        return;
    }

    panel.style.display = 'block';
    setStatus(licId, label(panel, 'labelStarting', 'Starting camera…'));

    let stream;
    try {
        stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
    } catch (e) {
        setStatus(licId, label(panel, 'labelDenied', 'Camera access denied.'), 'text-danger');
        panel.style.display = 'none';
        return;
    }

    activeStream = stream;
    video.srcObject = stream;
    await video.play();
    setStatus(licId, label(panel, 'labelPoint', 'Point your camera at the QR code…'));

    const track = stream.getVideoTracks()[0];
    const caps = track.getCapabilities ? track.getCapabilities() : {};
    if (caps.torch && torchBtn) {
        torchTrack = track;
        torchOn = false;
        torchBtn.style.display = 'inline-block';
        torchBtn.textContent = '💡';
    }

    const useNative = 'BarcodeDetector' in window;
    const detector = useNative ? new window.BarcodeDetector({ formats: ['qr_code'] }) : null;
    const canvas = useNative ? null : document.createElement('canvas');
    const ctx = canvas ? canvas.getContext('2d', { willReadFrequently: true }) : null;

    async function tick() {
        if (!activeStream) {
            return;
        }

        let raw = null;
        try {
            if (detector) {
                const codes = await detector.detect(video);
                if (codes.length) {
                    raw = codes[0].rawValue;
                }
            } else if (video.videoWidth) {
                canvas.width = video.videoWidth;
                canvas.height = video.videoHeight;
                ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
                const frame = ctx.getImageData(0, 0, canvas.width, canvas.height);
                const code = jsQR(frame.data, frame.width, frame.height);
                if (code) {
                    raw = code.data;
                }
            }
        } catch (e) {
            // Transient decode failure (blurry frame, etc.) — keep scanning.
        }

        if (raw) {
            const key = extractKey(raw);
            if (key) {
                const input = document.getElementById('ffessm-key-' + licId);
                if (input) {
                    input.value = key;
                }
                setStatus(licId, '✓ ' + label(panel, 'labelFound', 'Key found:') + ' ' + key, 'text-success fw-bold');
                window.showToast?.(label(panel, 'labelScanned', 'QR code scanned.'), 'success');
                activeTimer = setTimeout(() => window.stopQrScan(licId), 700);

                return;
            }
            setStatus(licId, label(panel, 'labelNoMatch', "That QR code doesn't look like an FFESSM key."), 'text-danger');
        }

        activeTimer = setTimeout(tick, 150);
    }

    tick();
};

window.stopQrScan = function (licId) {
    if (activeTimer) {
        clearTimeout(activeTimer);
        activeTimer = null;
    }
    if (activeStream) {
        activeStream.getTracks().forEach((t) => t.stop());
        activeStream = null;
    }
    torchTrack = null;
    torchOn = false;
    const panel = document.getElementById('qr-scanner-' + licId);
    if (panel) {
        panel.style.display = 'none';
    }
};

window.toggleQrTorch = function (licId, btn) {
    if (!torchTrack) {
        return;
    }
    torchTrack.applyConstraints({ advanced: [{ torch: !torchOn }] }).then(() => {
        torchOn = !torchOn;
        btn.textContent = torchOn ? '🔦' : '💡';
    }).catch(() => {});
};

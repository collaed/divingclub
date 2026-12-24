@if($widget['config']['html'] ?? '')
<div class="card dc-card mb-4">
    <div class="card-body">{!! \App\Helpers\HtmlSanitizer::clean($widget['config']['html']) !!}</div>
</div>
@endif

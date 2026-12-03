@props(['attempt'])
@php
    $ids = \App\Support\EditorHtml::sourceIds($attempt->snapshot['instructions_html'] ?? null, lesson: true);
    $pdfs = !$attempt->submitted_at && $attempt->expires_at->isFuture() && $ids
        ? $attempt->exam->media()->whereIn('editor_media.id', $ids)->where('editor_media.context', 'exam')
            ->where('editor_media.mime', 'application/pdf')->get() : collect();
@endphp
@foreach($pdfs as $pdf)
    <x-pdf-reader :source="route('editor-media.show', ['media' => $pdf, 'preview' => 1])"
        :title="$pdf->original_name" :expires="$attempt->expires_at->getTimestamp()" />
@endforeach

<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>Social scheduling approval | Learn Cambodia</title>
    <style>
        :root { color-scheme: light dark; font-family: system-ui, sans-serif; }
        body { margin: 0; background: Canvas; color: CanvasText; }
        main { max-width: 760px; margin: 2rem auto; padding: 0 1rem; }
        h1 { font-size: 1.65rem; } h2 { font-size: 1.1rem; }
        section { border: 1px solid GrayText; border-radius: 12px; padding: 1rem; margin: 1rem 0; }
        label { display: block; margin: .75rem 0; }
        textarea { width: 100%; box-sizing: border-box; padding: .75rem; border-radius: 6px; }
        button { background: #2256aa; color: white; border: 0; border-radius: 6px; padding: .75rem 1rem; font: inherit; cursor: pointer; }
        .body { white-space: pre-wrap; overflow-wrap: anywhere; }
        .media { display: flex; gap: .5rem; flex-wrap: wrap; }
        .media img { max-width: 140px; max-height: 140px; object-fit: contain; }
        video { max-width: 100%; max-height: 320px; }
        .meta { font-size: .875rem; overflow-wrap: anywhere; }
    </style>
</head>
<body>
<main>
    <h1>Review social scheduling</h1>
    <p>Learn Cambodia · Cambodia time (UTC+7)</p>
    <p>Only approve the drafts, destinations, attachments and times you intend to publish. Approval itself does not schedule or publish a post.</p>
    @isset($error)
        <p role="alert">{{ $error }}</p>
    @endisset
    @isset($posts)
        @foreach($posts as $post)
            <section>
                <h2>{{ $post['destination'] }}</h2>
                <p>{{ $post['provider'] }} · {{ $post['scheduled_at'] }}</p>
                <p class="body">{{ $post['body'] }}</p>
                <div class="media">
                    @for($i = 0; $i < $post['photo_count']; $i++)
                        <img src="{{ route('admin.social-media.posts.photo', ['post' => $post['post_id'], 'photo' => $i], false) }}" alt="Attachment {{ $i + 1 }}">
                    @endfor
                    @if($post['has_video'])
                        <video controls preload="metadata" src="{{ route('admin.social-media.posts.video', ['post' => $post['post_id']], false) }}"></video>
                    @endif
                </div>
                <p class="meta">Draft: {{ $post['post_id'] }} · {{ $post['photo_count'] }} photos · Video: {{ $post['has_video'] ? 'Yes' : 'No' }}</p>
            </section>
        @endforeach
    @endisset
    @isset($approval)
        <h2>Approval granted</h2>
        <p>Copy this code to your current ChatGPT conversation to authorize the exact reviewed batch. It is bound to your account and original OAuth grant. Do not share it elsewhere.</p>
        <label for="approval-code">Approval code</label>
        <textarea id="approval-code" readonly rows="6">{{ $approval }}</textarea>
        <p>No posts have been scheduled yet.</p>
    @elseif(isset($preview))
        <form method="post" action="{{ route('admin.social-media.mcp-schedule-approve', [], false) }}">
            @csrf
            <input type="hidden" name="preview_code" value="{{ $preview }}">
            <label><input type="checkbox" name="confirm" value="yes" required> I approve the exact posts, destinations, media and future times displayed above.</label>
            <button type="submit">Approve reviewed batch</button>
        </form>
    @else
        <form method="post" action="{{ route('admin.social-media.mcp-schedule-review', [], false) }}">
            @csrf
            <label for="preview-code">Preview code from ChatGPT</label>
            <textarea id="preview-code" name="preview_code" required maxlength="20000" rows="6" autocomplete="off" spellcheck="false"></textarea>
            <button type="submit">Review batch</button>
        </form>
    @endif
    <p><a href="{{ route('admin.social-media.index', [], false) }}">Return to Social Media Manager</a></p>
</main>
</body>
</html>

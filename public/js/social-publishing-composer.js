(() => {
    'use strict';
    const form = document.querySelector('[data-sm-composer]');
    if (!form) return;
    const body = form.querySelector('textarea[name="body"]');
    const counter = form.querySelector('[data-sm-count]');
    const notice = form.querySelector('[data-sm-compose-notice]');
    const update = () => { counter.textContent = body.value.length + ' / 3000'; };
    body.addEventListener('input', update);
    update();
    form.querySelectorAll('[data-sm-insert]').forEach(button => button.addEventListener('click', () => {
        const snippet = button.dataset.smInsert;
        const separator = body.value && !body.value.endsWith('\n') ? '\n\n' : '';
        const next = body.value + separator + snippet;
        if (next.length > body.maxLength) {
            notice.textContent = 'This text would exceed the 3,000-character limit.';
            return;
        }
        body.value = next;
        body.dispatchEvent(new Event('input', { bubbles: true }));
        notice.textContent = 'Text added. Review and edit before saving.';
        body.focus();
    }));
    const photos = form.querySelector('input[name="photos[]"]');
    const video = form.querySelector('input[name="video"]');
    const preview = form.querySelector('[data-sm-attachments]');
    const urls = [];
    function clearPreview() {
        urls.splice(0).forEach(url => URL.revokeObjectURL(url));
        preview.replaceChildren();
    }
    function render() {
        clearPreview();
        const images = Array.from(photos.files);
        const clips = Array.from(video.files);
        const libraryPhotos = form.querySelectorAll('input[name="media_ids[]"]:checked').length;
        const libraryVideo = Boolean(form.querySelector('select[name="video_media_id"]')?.value);
        const problems = [];
        if (images.length + libraryPhotos > 4) problems.push('Choose at most four photos, including Media Library selections.');
        if ((images.length || libraryPhotos) && (clips.length || libraryVideo)) problems.push('Choose photos or one video, not both.');
        if (clips.length && libraryVideo) problems.push('Choose one video source.');
        if (images.some(file => !['image/jpeg','image/png'].includes(file.type) || file.size > 5*1024*1024)) problems.push('Each photo must be JPEG or PNG and at most 5 MB.');
        if (clips.some(file => file.type !== 'video/mp4' || file.size > 20*1024*1024)) problems.push('Choose an MP4 video of at most 20 MB.');
        for (const file of [...images.slice(0,4), ...clips.slice(0,1)]) {
            const item = document.createElement('div');
            const name = document.createElement('small');
            name.textContent = file.name;
            if (['image/jpeg','image/png'].includes(file.type) && file.size <= 5*1024*1024) {
                const img = document.createElement('img');
                const url = URL.createObjectURL(file);
                urls.push(url);
                img.src = url;
                img.alt = 'Selected photo';
                item.append(img);
            } else if (file.type === 'video/mp4' && file.size <= 20*1024*1024) {
                const player = document.createElement('video');
                const url = URL.createObjectURL(file);
                urls.push(url);
                player.src = url;
                player.controls = true;
                player.preload = 'metadata';
                player.playsInline = true;
                player.className = 'sm-video-preview';
                player.setAttribute('aria-label', 'Selected video');
                item.append(player);
            }
            item.append(name);
            preview.append(item);
        }
        if (libraryPhotos || libraryVideo) {
            const note = document.createElement('small');
            note.textContent = libraryPhotos + ' library photo(s)' + (libraryVideo ? ' and 1 library video' : '') + ' selected.';
            preview.append(note);
        }
        form.querySelector('[data-sm-media-notice]').textContent = problems.join(' ');
    }
    form.addEventListener('change', event => {
        if (event.target.matches('input[name="photos[]"], input[name="video"], input[name="media_ids[]"], select[name="video_media_id"]')) render();
    });
    window.addEventListener('pagehide', clearPreview);
    window.addEventListener('pageshow', render);
    render();
})();

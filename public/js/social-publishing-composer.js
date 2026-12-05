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
    const featuredInputs=form.querySelector('[data-sm-featured-inputs]');
    const featuredItems=form.querySelector('[data-sm-featured-items]');
    const featuredNotice=form.querySelector('[data-sm-featured-notice]');
    const featuredCount=form.querySelector('[data-sm-featured-count]');
    const featured=()=>Array.from(featuredInputs.querySelectorAll('input[name="featured_refs[]"]'));
    const manual=()=>Array.from(form.querySelectorAll('input[name="media_ids[]"]:checked'));
    const hasVideo=()=>Boolean(video.files.length || form.querySelector('select[name="video_media_id"]')?.value);
    const hasMember=()=>Boolean(form.querySelector('input[name="page_ids[]"][data-provider="linkedin-member"]:checked'));
    const memberImages=form.dataset.memberImages==='1';
    const memberVideo=form.dataset.memberVideo==='1';
    const photoLimit=()=>hasMember() ? (memberImages ? 1 : 0) : 4;
    function renderFeatured(){
        featuredItems.replaceChildren();
        featuredCount.textContent=featured().length+' / '+photoLimit();
        for(const input of featured()){
            const card=document.createElement('div');
            const img=document.createElement('img');img.src=input.dataset.preview;img.alt=input.dataset.title;img.loading='lazy';
            const title=document.createElement('strong');title.textContent=input.dataset.title;
            const hint=document.createElement('small');hint.textContent=input.dataset.mime==='image/webp'?'WebP → JPEG on save':'Featured image';
            const remove=document.createElement('button');remove.type='button';remove.className='sm-button';remove.textContent='Remove';
            remove.setAttribute('aria-label','Remove featured image: '+input.dataset.title);
            remove.addEventListener('click',()=>{input.remove();featuredNotice.textContent='Featured image removed. You can select another cover or upload a photo.';render();});
            card.append(img,title,hint,remove);featuredItems.append(card);
        }
    }
    form.addEventListener('sm:add-featured',event=>{
        const detail=event.detail;
        const cover=detail.cover;
        const message=text=>{detail.message=text;featuredNotice.textContent=text;};
        if(!cover){message('No supported featured image is available. You can add a photo manually.');return;}
        let previewUrl;
        try {previewUrl=new URL(cover.preview_url,location.href);if(previewUrl.origin!==location.origin||!['http:','https:'].includes(previewUrl.protocol))throw Error();}
        catch {message('Featured image is unavailable. Choose a photo manually.');return;}
        if(featured().some(input=>input.dataset.mediaId===String(cover.media_id)) || manual().some(input=>input.value===String(cover.media_id))){message('This featured image is already selected.');return;}
        if(hasMember()&&!memberImages){message('Text added. LinkedIn personal profiles do not support attachments.');return;}
        if(hasVideo()){message('Text added. Remove the selected video before adding a photo.');return;}
        if(photos.files.length+manual().length+featured().length>=photoLimit()){message(hasMember()?'Text added. LinkedIn personal profiles support one photo; remove a photo to attach another cover.':'Text added. Four-photo limit reached; remove a photo to attach another cover.');return;}
        const input=document.createElement('input');input.type='hidden';input.name='featured_refs[]';input.value=cover.ref;
        input.dataset.mediaId=String(cover.media_id);input.dataset.preview=previewUrl.href;input.dataset.title=cover.title;input.dataset.mime=cover.mime;
        featuredInputs.append(input);render();message('Featured image attached. Review or remove it below.');
    });
    function clearPreview() {
        urls.splice(0).forEach(url => URL.revokeObjectURL(url));
        preview.replaceChildren();
    }
    function render() {
        clearPreview();
        const images = Array.from(photos.files);
        const clips = Array.from(video.files);
        const libraryPhotos = manual().length;
        const featuredPhotos = featured().length;
        renderFeatured();
        const libraryVideo = Boolean(form.querySelector('select[name="video_media_id"]')?.value);
        const problems = [];
        if (images.length + libraryPhotos + featuredPhotos > 4) problems.push('Choose at most four photos, including Media Library selections.');
        if ((images.length || libraryPhotos || featuredPhotos) && (clips.length || libraryVideo)) problems.push('Choose photos or one video, not both.');
        if (hasMember()) {
            if (!memberImages && (images.length || libraryPhotos || featuredPhotos)) problems.push('LinkedIn personal profiles do not support photos when member images are disabled.');
            if (memberImages && images.length+libraryPhotos+featuredPhotos>1) problems.push('LinkedIn personal profiles support one photo per post.');
            if (!memberVideo && (clips.length || libraryVideo)) problems.push('LinkedIn personal profiles do not support video yet.');
        }
        if (featured().some(input=>manual().some(other=>other.value===input.dataset.mediaId))) problems.push('Remove duplicate featured and Media Library selections.');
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
        for(const input of manual().slice(0,4)){
            const source=input.closest('[data-media-row]')?.querySelector('img');
            if(!source)continue;
            const item=document.createElement('div');
            const img=document.createElement('img');img.src=source.src;img.alt='Selected library photo';img.loading='lazy';
            const name=document.createElement('small');name.textContent=input.parentElement.textContent.trim();
            const remove=document.createElement('button');remove.type='button';remove.className='sm-button';remove.textContent='Remove';
            remove.addEventListener('click',()=>{input.checked=false;render();});
            item.append(img,name,remove);preview.append(item);
        }
        if(libraryVideo){
            const select=form.querySelector('select[name="video_media_id"]');
            const option=select.selectedOptions[0];
            const item=document.createElement('div');
            if(option.dataset.preview){
                const player=document.createElement('video');player.src=option.dataset.preview;player.controls=true;player.preload='metadata';player.playsInline=true;player.className='sm-video-preview';player.setAttribute('aria-label','Selected library video');item.append(player);
            }
            const name=document.createElement('small');name.textContent=option.textContent;
            const remove=document.createElement('button');remove.type='button';remove.className='sm-button';remove.textContent='Remove';
            remove.addEventListener('click',()=>{select.value='';render();});
            item.append(name,remove);preview.append(item);
        }
        form.querySelector('[data-sm-media-notice]').textContent = problems.join(' ');
    }
    form.addEventListener('change', event => {
        if (event.target.matches('input[name="photos[]"], input[name="video"], input[name="media_ids[]"], select[name="video_media_id"], input[name="page_ids[]"]')) render();
    });
    const library=form.querySelector('[data-sm-library]');
    if(library){
        const query=library.querySelector('[data-sm-library-query]'),type=library.querySelector('[data-sm-library-type]');
        const grid=library.querySelector('[data-sm-library-photos]'),videos=library.querySelector('[data-sm-library-videos]');
        const status=library.querySelector('[data-sm-library-status]'),more=library.querySelector('[data-sm-library-more]');
        const videoSelect=form.querySelector('select[name="video_media_id"]');
        let page=1,active=null;
        async function search(append=false){
            if(active)active.abort();
            const controller=new AbortController();active=controller;
            if(!append)page=1;
            const isVideo=type.value==='video';
            grid.hidden=isVideo;videos.hidden=!isVideo;more.disabled=true;
            status.textContent='Searching media…';
            try{
                const url=new URL(library.dataset.url,location.href);
                url.searchParams.set('q',query.value.trim());url.searchParams.set('type',type.value);url.searchParams.set('page',String(page));
                const response=await fetch(url,{credentials:'same-origin',headers:{Accept:'application/json'},signal:controller.signal});
                if(!response.ok)throw Error();
                const data=await response.json();if(active!==controller)return;
                if(!append){
                    for(const row of grid.querySelectorAll('[data-media-row]')){if(!row.querySelector('input').checked)row.remove();else row.hidden=false;}
                    videos.replaceChildren();
                }
                for(const item of data.items){
                    const url=new URL(item.url,location.href);if(url.origin!==location.origin)continue;
                    const id=String(item.id);if(!/^\d+$/.test(id))continue;
                    if(isVideo){
                        if(!Array.from(videoSelect.options).some(o=>o.value===id)){const option=new Option(item.name,id);option.dataset.preview=url.href;videoSelect.add(option);}
                        if(Array.from(videos.children).some(r=>r.dataset.id===id))continue;
                        const row=document.createElement('div');row.dataset.id=id;row.className='sm-library-video-row';
                        const name=document.createElement('small');name.textContent=item.name;
                        const button=document.createElement('button');button.type='button';button.className='sm-button';button.textContent='Select';
                        button.addEventListener('click',()=>{videoSelect.value=id;videoSelect.dispatchEvent(new Event('change',{bubbles:true}));status.textContent='Video selected: '+item.name;});
                        row.append(name,button);videos.append(row);
                    }else{
                        if(Array.from(grid.querySelectorAll('input')).some(input=>input.value===id))continue;
                        const row=document.createElement('label');row.className='sm-media-choice';row.dataset.mediaRow='';
                        const img=document.createElement('img');img.src=url.href;img.alt='';img.loading='lazy';
                        const span=document.createElement('span');const input=document.createElement('input');input.type='checkbox';input.name='media_ids[]';input.value=id;
                        span.append(input,document.createTextNode(' '+item.name));row.append(img,span);grid.append(row);
                    }
                }
                status.textContent=data.items.length?'Select media. Checked photos remain selected across searches.':'No matching supported media. Existing selections are retained.';
                more.hidden=!data.has_more;more.textContent='Load more';render();
            }catch(error){if(error.name!=='AbortError'&&active===controller){status.textContent='Media search unavailable. Try again.';if(append)page--;}}
            finally{if(active===controller)more.disabled=false;}
        }
        library.querySelector('[data-sm-library-search]').addEventListener('click',()=>search());
        query.addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();search();}});
        type.addEventListener('change',()=>search());
        more.addEventListener('click',()=>{if(more.textContent==='Browse more')search();else{page++;search(true);}});
    }
    window.addEventListener('pagehide', clearPreview);
    window.addEventListener('pageshow', render);
    render();
})();

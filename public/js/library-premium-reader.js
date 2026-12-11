// Dedicated reading workspace. All document and audio requests use existing scoped endpoints.
const reader=document.querySelector('[data-book-reader]');
const by=name=>reader.querySelector('[data-'+name+']');
const stage=by('stage'), pages=by('pages'), status=by('status');
const expires=Date.parse(reader.dataset.expires);
let pdf,task,closed=false,zoom=100,fit='width',current=1,slots=[],version=0,baseRatio=1.414,firstWidth=595,firstHeight=842;
let scrollFrame=0,resizeTimer,deadline;
const jobs=new Map();
const bookmarkButton=by('bookmark'), personal=by('personal-bookmarks'), bookmarkNote=by('bookmark-note');
const readingKey=/^[a-f0-9]{64}$/.test(reader.dataset.readingKey||'')?'learncambodia.library.ui42.'+reader.dataset.readingKey:null;
let place={page:1,bookmarks:[]}, placeReady=false, lastWritten='';
const validPage=n=>Number.isInteger(n)&&n>=1&&n<=10000;
function loadPlace(){
    if(!readingKey)return;
    try{
        const saved=JSON.parse(localStorage.getItem(readingKey)||'null');
        if(saved&&typeof saved==='object'){
            place.page=validPage(saved.page)?saved.page:1;
            place.bookmarks=Array.isArray(saved.bookmarks)?[...new Set(saved.bookmarks.filter(validPage))].slice(0,50):[];
        }
    }catch{/* Corrupt or unavailable storage must not block reading. */}
}
function remember(){
    if(!placeReady||closed||!readingKey||!pdf)return;
    place.page=current;
    const data=JSON.stringify(place);
    if(data===lastWritten)return;
    lastWritten=data;
    let persistent=true;
    try{localStorage.setItem(readingKey,data);}
    catch{persistent=false;}
    if(bookmarkNote)bookmarkNote.textContent=persistent?'Saved on this browser only.':'Browser storage unavailable; changes last until you close the reader.';
}
function syncPersonal(){
    if(!bookmarkButton)return;
    const marked=place.bookmarks.includes(current);
    bookmarkButton.disabled=closed||!pdf||!placeReady;
    bookmarkButton.setAttribute('aria-pressed',String(marked));
    const label=marked?'Remove bookmark from current page':'Bookmark current page';
    bookmarkButton.setAttribute('aria-label',label);bookmarkButton.title=label;
    personal?.querySelectorAll('[data-personal-page]').forEach(el=>el.setAttribute('aria-current',String(Number(el.dataset.personalPage)===current)));
}
function renderPersonal(){
    if(!personal)return;
    personal.replaceChildren();
    if(!place.bookmarks.length){const note=document.createElement('p');note.textContent='No page bookmarks yet.';personal.append(note);}
    for(const page of [...place.bookmarks].sort((a,b)=>a-b)){
        const button=document.createElement('button');button.type='button';button.dataset.personalPage=String(page);button.textContent='Page '+page;
        button.addEventListener('click',()=>jump(page));personal.append(button);
    }
    syncPersonal();
}
bookmarkButton?.addEventListener('click',()=>{
    if(check()||!placeReady||!pdf)return;
    const index=place.bookmarks.indexOf(current);
    if(index>=0)place.bookmarks.splice(index,1);
    else if(place.bookmarks.length<50)place.bookmarks.push(current);
    else{bookmarkNote.textContent='Maximum 50 bookmarks. Remove one before adding another.';return;}
    remember();renderPersonal();
});
loadPlace();
const controls=['prev','next','page','minus','plus'];
const sameOrigin=url=>{const value=new URL(url,location.href);if(value.origin!==location.origin||!['http:','https:'].includes(value.protocol))throw Error('Invalid document source');return value.href;};
function message(text){status.textContent=text;status.hidden=!text;}
function sync(){
    by('page').value=current;by('total').textContent=' / '+(pdf?.numPages??'—');by('zoom').value=zoom+'%';
    by('prev').disabled=closed||!pdf||current===1;by('next').disabled=closed||!pdf||current===pdf.numPages;
    by('minus').disabled=closed||!pdf||zoom<=50;by('plus').disabled=closed||!pdf||zoom>=250;
    by('page').disabled=closed||!pdf;
    reader.querySelectorAll('[data-fit]').forEach(el=>{el.disabled=closed||!pdf;el.setAttribute('aria-pressed',String(el.dataset.fit===fit));});
    reader.querySelectorAll('[data-jump]').forEach(el=>el.setAttribute('aria-current',String(Number(el.dataset.jump)===current)));
    syncPersonal();
}
const audio=by('audio'), tracks=[...reader.querySelectorAll('[data-track]')];let trackIndex=-1,repeat=false;
function selectTrack(index,play=false){
    if(closed||!audio||index<0||index>=tracks.length)return;
    trackIndex=index;const button=tracks[index];audio.src=sameOrigin(button.dataset.track);
    audio.playbackRate=Number(by('speed').value);by('track-label').textContent=button.dataset.trackTitle;
    tracks.forEach((el,i)=>el.setAttribute('aria-current',String(i===index)));button.closest('details').open=true;
    by('track-prev').disabled=index===0;by('track-next').disabled=index===tracks.length-1;
    by('audio-status').textContent='';
    if(play)audio.play().catch(()=>{if(!closed)by('audio-status').textContent='Press Play to listen.';});
}
if(audio){
    tracks.forEach((el,i)=>el.addEventListener('click',()=>selectTrack(i,true)));
    by('track-prev').addEventListener('click',()=>selectTrack(trackIndex-1,true));
    by('track-next').addEventListener('click',()=>selectTrack(trackIndex+1,true));
    by('speed').addEventListener('change',()=>{audio.playbackRate=Number(by('speed').value);});
    by('repeat').addEventListener('click',()=>{repeat=!repeat;audio.loop=repeat;by('repeat').setAttribute('aria-pressed',String(repeat));});
    audio.addEventListener('ended',()=>{if(!repeat)selectTrack(trackIndex+1,true);});
    audio.addEventListener('error',()=>{if(!closed)by('audio-status').textContent='Audio could not be opened. Check your access.';});
    selectTrack(0);
}
function release(text){
    if(closed)return;closed=true;++version;clearInterval(deadline);clearTimeout(resizeTimer);cancelAnimationFrame(scrollFrame);
    jobs.forEach(job=>job.render?.cancel());jobs.clear();task?.destroy().catch(()=>{});pages.replaceChildren();slots=[];
    if(audio){audio.pause();audio.removeAttribute('src');audio.load();by('player').hidden=true;}
    by('download')?.remove();reader.querySelectorAll('[data-jump],[data-track],[data-personal-page]').forEach(el=>el.disabled=true);sync();message(text);
}
function check(){if(!closed&&Number.isFinite(expires)&&Date.now()>=expires)release('Your loan has expired. Return to the item to borrow it again.');return closed;}
function width(){
    const available=Math.max(100,stage.clientWidth-48);
    const w=fit==='page'?Math.min(available,Math.max(100,stage.clientHeight-48)/baseRatio):Math.min(available,1100);
    return w*zoom/100;
}
function sizeSlot(el){const w=width();el.style.width=w+'px';el.style.height=(w*Number(el.dataset.ratio||baseRatio))+'px';}
function jump(number){
    if(check()||!pdf||!Number.isFinite(number))return;
    current=Math.max(1,Math.min(pdf.numPages,Math.trunc(number)));
    stage.scrollTop=pages.offsetTop+slots[current-1].offsetTop;
    sync();remember();schedule();
}
function reflow(){
    if(check()||!pdf)return;
    ++version;jobs.forEach(job=>job.render?.cancel());jobs.clear();
    slots.forEach(el=>{el.replaceChildren();sizeSlot(el);});
    jump(current);
}
async function renderPage(index){
    if(check()||jobs.has(index)||slots[index]?.querySelector('canvas'))return;
    const slot=slots[index], stamp=version, job={render:null};jobs.set(index,job);
    try{
        const paper=await pdf.getPage(index+1);
        if(closed||stamp!==version||jobs.get(index)!==job)return;
        const base=paper.getViewport({scale:1});
        const oldHeight=slot.offsetHeight, above=slot.offsetTop<slots[current-1].offsetTop;
        slot.dataset.ratio=base.height/base.width;sizeSlot(slot);
        if(above)stage.scrollTop+=slot.offsetHeight-oldHeight;
        const view=paper.getViewport({scale:width()/base.width});
        const d=Math.min(devicePixelRatio||1,2,Math.sqrt(8000000/(view.width*view.height)));
        const canvas=document.createElement('canvas');canvas.width=Math.max(1,Math.floor(view.width*d));canvas.height=Math.max(1,Math.floor(view.height*d));
        canvas.style.width=view.width+'px';canvas.style.height=view.height+'px';
        canvas.setAttribute('role','img');canvas.setAttribute('aria-label','Page '+(index+1)+' of '+pdf.numPages);
        job.render=paper.render({canvas,viewport:view,transform:[d,0,0,d,0,0]});await job.render.promise;
        if(closed||stamp!==version||jobs.get(index)!==job)return;
        slot.replaceChildren(canvas);
        const text=await paper.getTextContent();
        if(!closed&&stamp===version&&jobs.get(index)===job){
            const accessible=document.createElement('div');accessible.className='sr-only';accessible.dataset.pageText='';
            accessible.textContent=text.items.filter(x=>typeof x.str==='string').map(x=>x.str+(x.hasEOL?'\n':' ')).join('');
            slot.append(accessible);
        }
    }catch(error){if(!closed&&stamp===version&&jobs.get(index)===job&&error?.name!=='RenderingCancelledException')message('A page could not be rendered. Try another page or reload.');}
    finally{if(jobs.get(index)===job)jobs.delete(index);}
}
function visible(){
    if(check()||!slots.length)return;
    const top=Math.max(0,stage.scrollTop-pages.offsetTop),mid=top+Math.min(stage.clientHeight/3,150);
    let lo=0,hi=slots.length-1;
    while(lo<hi){const m=Math.floor((lo+hi)/2);if(slots[m].offsetTop+slots[m].offsetHeight<mid)lo=m+1;else hi=m;}
    current=lo+1;sync();remember();
    const keep=new Set();for(let i=Math.max(0,lo-2);i<=Math.min(slots.length-1,lo+3);i++)keep.add(i);
    jobs.forEach((job,i)=>{if(!keep.has(i)){job.render?.cancel();jobs.delete(i);}});
    slots.forEach((el,i)=>{if(!keep.has(i)&&el.childElementCount)el.replaceChildren();});
    for(const i of keep)renderPage(i);
}
function schedule(){if(scrollFrame)return;scrollFrame=requestAnimationFrame(()=>{scrollFrame=0;visible();});}
stage.addEventListener('scroll',schedule,{passive:true});
by('prev').addEventListener('click',()=>jump(current-1));by('next').addEventListener('click',()=>jump(current+1));
by('page').addEventListener('change',event=>jump(Number(event.target.value)));
by('minus').addEventListener('click',()=>{zoom=Math.max(50,zoom-25);reflow();});
by('plus').addEventListener('click',()=>{zoom=Math.min(250,zoom+25);reflow();});
reader.querySelectorAll('[data-fit]').forEach(el=>el.addEventListener('click',()=>{fit=el.dataset.fit;zoom=100;reflow();}));
by('chapters').addEventListener('click',event=>{const button=event.target.closest('[data-jump]');if(button)jump(Number(button.dataset.jump));});
const sidebar=reader.querySelector('#book-contents');
function toggleSidebar(hide){sidebar.hidden=hide;by('contents').setAttribute('aria-expanded',String(!hide));by('contents').textContent=hide?'Show contents':'Hide contents';reflow();}
by('contents').addEventListener('click',()=>toggleSidebar(!sidebar.hidden));if(matchMedia('(max-width:48rem)').matches)toggleSidebar(true);
function fullState(){const active=document.fullscreenElement===reader;by('full').textContent=active?'Exit full screen':'Full screen';by('full').setAttribute('aria-pressed',String(active));}
by('full').addEventListener('click',async()=>{try{if(document.fullscreenElement===reader)await document.exitFullscreen();else if(reader.requestFullscreen)await reader.requestFullscreen();else message('Browser full screen is unavailable. The reader already fills this viewport.');}catch{message('Browser full screen is unavailable. The reader already fills this viewport.');}});
document.addEventListener('fullscreenchange',()=>{fullState();reflow();});
window.addEventListener('resize',()=>{clearTimeout(resizeTimer);resizeTimer=setTimeout(reflow,150);});
stage.addEventListener('keydown',event=>{if(event.key==='ArrowRight'){event.preventDefault();jump(current+1);}if(event.key==='ArrowLeft'){event.preventDefault();jump(current-1);}});
async function bookmarks(){
    if(by('chapters').children.length)return;
    const outline=await pdf.getOutline();if(check())return;
    let count=0;
    async function walk(items,depth=0){for(const item of items??[]){if(check()||count>=200||depth>8)return;
        try{const dest=typeof item.dest==='string'?await pdf.getDestination(item.dest):item.dest;if(Array.isArray(dest)){const index=typeof dest[0]==='number'?dest[0]:await pdf.getPageIndex(dest[0]);if(check())return;if(index>=0&&index<pdf.numPages){const btn=document.createElement('button');btn.type='button';btn.dataset.jump=String(index+1);btn.textContent=(item.title||'Page '+(index+1));by('chapters').append(btn);count++;}}}catch{}
        await walk(item.items,depth+1);
    }}
    await walk(outline);if(!check()&&!by('chapters').children.length){const note=document.createElement('p');note.textContent='Use the page controls to navigate this PDF.';by('chapters').append(note);}
}
async function open(){
    if(check())return;
    try{
        const root=new URL(sameOrigin(reader.dataset.pdfRoot));
        const engine=await import(new URL('pdf.js',root).href);if(check())return;
        engine.GlobalWorkerOptions.workerSrc=new URL('pdf.worker.js',root).href;
        task=engine.getDocument({url:sameOrigin(reader.dataset.source),cMapUrl:new URL('cmaps/',root).href,cMapPacked:true,standardFontDataUrl:new URL('standard_fonts/',root).href,wasmUrl:new URL('wasm/',root).href,iccUrl:new URL('iccs/',root).href,enableXfa:false,isEvalSupported:false});
        pdf=await task.promise;if(check())return;
        if(pdf.numPages>10000)throw Error('Document exceeds reader limit');
        const first=await pdf.getPage(1);if(check())return;
        const base=first.getViewport({scale:1});firstWidth=base.width;firstHeight=base.height;baseRatio=firstHeight/firstWidth;
        const fragment=document.createDocumentFragment();
        for(let i=0;i<pdf.numPages;i++){const el=document.createElement('div');el.className='lc-book-page';sizeSlot(el);slots.push(el);fragment.append(el);}
        pages.append(fragment);by('page').max=pdf.numPages;
        if(readingKey){
            place.bookmarks=place.bookmarks.filter(n=>n<=pdf.numPages);
            const explicit=Number(reader.dataset.initialPage);
            placeReady=true;
            current=validPage(explicit)?Math.min(explicit,pdf.numPages):Math.min(place.page,pdf.numPages);
            renderPersonal();
        }
        message('');jump(current);bookmarks().catch(()=>{});
    }catch{if(!closed)message('The PDF could not be opened. Check your access or reload the reader.');}
}
if(Number.isFinite(expires))deadline=setInterval(check,1000);
window.addEventListener('pagehide',()=>release('Reader closed.'),{once:true});
window.addEventListener('pageshow',event=>{if(event.persisted&&closed)location.reload();});
open();

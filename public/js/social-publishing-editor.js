(() => {
    'use strict';
    const styles = {bold:[0x1D5D4,0x1D5EE,0x1D7EC], italic:[0x1D608,0x1D622,null]};
    function unstyle(text) {
        return Array.from(text).map(c => {
            const n = c.codePointAt(0);
            for (const [upper,lower,digit] of Object.values(styles)) {
                if (n >= upper && n < upper + 26) return String.fromCharCode(65+n-upper);
                if (n >= lower && n < lower + 26) return String.fromCharCode(97+n-lower);
                if (digit && n >= digit && n < digit + 10) return String.fromCharCode(48+n-digit);
            }
            return c;
        }).join('').replace(/([A-Za-z0-9])[\u0332\u0336]/g,'$1');
    }
    // Preserve machine-readable links, hashtags and mentions when styling ordinary text.
    function protectTokens(text, transform) {
        return text.split(/(https?:\/\/[^\s]+|www\.[^\s]+|[#@][\p{L}\p{M}\p{N}_]+)/gu).map((part,index)=>index%2?part:transform(part)).join('');
    }
    function stylize(text, action) {
        const plain = unstyle(text);
        if (action === 'clear') return plain;
        if (action === 'underline' || action === 'strike') return plain.replace(/[A-Za-z0-9]/g,c=>c+(action==='underline'?'\u0332':'\u0336'));
        const [upper,lower,digit] = styles[action];
        return plain.replace(/[A-Za-z0-9]/g,c=>{
            const n=c.charCodeAt(0);
            if(n>=65&&n<=90)return String.fromCodePoint(upper+n-65);
            if(n>=97&&n<=122)return String.fromCodePoint(lower+n-97);
            return digit?String.fromCodePoint(digit+n-48):c;
        });
    }
    document.querySelectorAll('[data-sm-editor]').forEach(editor=>{
        const body=editor.querySelector('textarea');
        const count=editor.querySelector('[data-sm-count]');
        const notice=editor.querySelector('[data-sm-editor-notice]');
        const snapshot=()=>({value:body.value,start:body.selectionStart,end:body.selectionEnd});
        let history=[snapshot()], cursor=0, restoring=false;
        function update(){
            count.textContent=body.value.length+' / 3000';
            if(!restoring && history[cursor].value!==body.value){
                history=history.slice(0,cursor+1);
                history.push(snapshot());
                if(history.length>100)history.shift();
                cursor=history.length-1;
            }
        }
        body.addEventListener('input',update);
        update();
        function insert(text, start=body.selectionStart, end=body.selectionEnd, select=false){
            if(body.value.length-(end-start)+text.length>body.maxLength){
                notice.textContent='This would exceed the 3,000-character limit.';
                return false;
            }
            history[cursor]=snapshot();
            body.setRangeText(text,start,end,select?'select':'end');
            body.dispatchEvent(new Event('input',{bubbles:true}));
            body.focus();
            notice.textContent='';
            return true;
        }
        function restore(next){
            if(next<0||next>=history.length)return;
            cursor=next; restoring=true;
            const state=history[cursor];
            body.value=state.value; body.setSelectionRange(state.start,state.end);
            body.dispatchEvent(new Event('input',{bubbles:true})); restoring=false;body.focus();
        }
        editor.querySelectorAll('[data-sm-format]').forEach(button=>{
            button.addEventListener('mousedown',e=>e.preventDefault());
            button.addEventListener('click',()=>{
                const action=button.dataset.smFormat;
                const selected=body.value.slice(body.selectionStart,body.selectionEnd);
                if(action==='undo'||action==='redo'){restore(cursor+(action==='undo'?-1:1));return;}
                if(styles[action]||['underline','strike','clear'].includes(action)){
                    if(!selected){notice.textContent='Select text first.';body.focus();return;}
                    const next=protectTokens(selected,text=>stylize(text,action));
                    if(next===selected){notice.textContent='No applicable styled characters in this selection.';body.focus();return;}
                    insert(next,body.selectionStart,body.selectionEnd,true);return;
                }
                if(action==='selectall'){body.focus();body.select();return;}
                if(action==='copy'){
                    if(!navigator.clipboard?.writeText){notice.textContent='Select text and use your device copy command.';return;}
                    navigator.clipboard.writeText(selected||body.value).then(()=>{notice.textContent='Text copied.';},()=>{notice.textContent='Copy unavailable. Use your device copy command.';});return;
                }
                if(['upper','lower','trim'].includes(action)){
                    if(!selected){notice.textContent='Select text first.';body.focus();return;}
                    const next=action==='upper'?protectTokens(selected,text=>text.toLocaleUpperCase()):action==='lower'?protectTokens(selected,text=>text.toLocaleLowerCase()):selected.split('\n').map(line=>line.trim().replace(/[ \t]+/g,' ')).join('\n').replace(/\n{3,}/g,'\n\n');
                    insert(next,body.selectionStart,body.selectionEnd,true);return;
                }
                if(action==='link'){
                    const value=window.prompt('Enter a public HTTPS or HTTP link','https://');
                    if(!value)return;
                    try{const url=new URL(value);if(!['http:','https:'].includes(url.protocol)||url.username||url.password)throw Error();insert((selected?selected+'\n':'')+url.href);}catch{notice.textContent='Enter a valid HTTP or HTTPS link.';}
                    return;
                }
                if(action==='hashtag'){
                    const tag=unstyle(selected).replace(/[^\p{L}\p{M}\p{N}_]/gu,'');
                    if(!tag){notice.textContent='Select the words to turn into a hashtag.';body.focus();return;}
                    insert('#'+tag);return;
                }
                const lines=selected.split('\n');
                const text=({heading:()=> (selected||'Heading')+'\n',bullets:()=>lines.map(l=>'• '+l).join('\n'),numbers:()=>lines.map((l,i)=>(i+1)+'. '+l).join('\n'),checklist:()=>lines.map(l=>'☐ '+l).join('\n'),indent:()=>lines.map(l=>'    '+l).join('\n'),quote:()=>lines.map(l=>'❝ '+l).join('\n'),divider:()=> '\n──────────\n'})[action];
                if(text)insert(text());
            });
        });
        editor.querySelectorAll('[data-sm-emoji-value]').forEach(button=>button.addEventListener('click',()=>{if(insert(button.dataset.smEmojiValue))button.closest('details').open=false;}));
        const picker=editor.querySelector('[data-sm-picker]');
        const type=editor.querySelector('[data-sm-content-type]');
        const query=editor.querySelector('[data-sm-content-query]');
        const results=editor.querySelector('[data-sm-content-results]');
        const status=editor.querySelector('[data-sm-content-status]');
        const more=editor.querySelector('[data-sm-content-more]');
        if(!picker || !type || !query || !results || !status || !more)return;
        let page=1, active, loaded=false, timer;
        function showState(message){
            const row=document.createElement('tr'),cell=document.createElement('td');
            cell.colSpan=3;cell.className='sm-content-state';cell.textContent=message;
            row.append(cell);results.replaceChildren(row);
        }
        async function search(append=false){
            if(active)active.abort();
            const controller=new AbortController();active=controller;
            if(!append){page=1;loaded=false;showState('Loading published content…');}
            more.hidden=true;more.disabled=true;status.textContent='Searching published content…';
            try{
                const url=new URL(editor.dataset.smSearchUrl,location.href);
                if(url.origin!==location.origin)throw Error('Search origin mismatch');
                url.searchParams.set('type',type.value);url.searchParams.set('q',query.value.trim());url.searchParams.set('page',String(page));
                const response=await fetch(url,{headers:{Accept:'application/json'},credentials:'same-origin',signal:controller.signal});
                if(!response.ok)throw Error('Search failed');
                const data=await response.json();
                if(active!==controller)return;
                if(!Array.isArray(data.items))throw Error('Invalid search response');
                if(!append)results.replaceChildren();
                for(const item of data.items){
                    if(!item || typeof item.title!=='string' || !['course','quiz','exam','article','book'].includes(item.type) || typeof item.url!=='string')continue;
                    const row=document.createElement('tr');
                    const info=document.createElement('td');
                    const typeCell=document.createElement('td');
                    const actions=document.createElement('td');
                    const title=document.createElement('strong');title.textContent=item.title;
                    const label=document.createElement('small');label.textContent=item.type.charAt(0).toUpperCase()+item.type.slice(1);
                    const link=document.createElement('a');link.textContent='Open';link.className='sm-link';
                    let target;
                    try{target=new URL(item.url,location.href);}
                    catch{continue;}
                    if(target.origin!==location.origin||!['http:','https:'].includes(target.protocol)||target.username||target.password)continue;
                    link.href=target.href;link.target='_blank';link.rel='noopener noreferrer';
                    info.append(title);typeCell.append(label);
                    if(editor.closest('[data-sm-composer]') && item.featured_photo){
                        const cover=document.createElement('small');cover.textContent='Featured image available';info.append(cover);
                    }
                    const add=document.createElement('button');add.type='button';add.className='sm-button';add.textContent='Add post';
                    add.addEventListener('click',()=>{
                        if(body.value.includes(target.href)){
                            const composer=editor.closest('[data-sm-composer]');
                            if(composer && item.featured_photo){
                                const detail={cover:item.featured_photo,message:''};
                                composer.dispatchEvent(new CustomEvent('sm:add-featured',{detail}));
                                status.textContent='Text already in the draft. '+detail.message;
                            }else status.textContent='This link is already in the draft.';
                            return;
                        }
                        const separator=body.value?'\n\n':'';
                        const copy=typeof item.post_text==='string' && item.post_text.includes(item.url) ? item.post_text : null;
                        if(!copy){status.textContent='Promotional text is unavailable. Refresh the page and search again.';return;}
                        if(insert(separator+copy,body.value.length,body.value.length)){
                            const composer=editor.closest('[data-sm-composer]');
                            const detail={cover:item.featured_photo,message:''};
                            if(composer)composer.dispatchEvent(new CustomEvent('sm:add-featured',{detail}));
                            status.textContent='Promotional post added. '+(detail.message||'Review and edit before saving.');
                        }
                    });
                    actions.append(link,add);row.append(info,typeCell,actions);results.append(row);
                }
                loaded=true;more.hidden=!data.has_more;
                const total=results.childElementCount;
                status.textContent=total?total+' result(s) shown. Add an editable promotional post.':'No matching published content.';
                if(!total)showState('No matching published content. Try another title or content type.');
            }catch(error){
                if(error.name!=='AbortError'&&active===controller){
                    status.textContent='Search unavailable. Please try again.';
                    if(append){page--;more.hidden=false;}
                    else showState('Unable to load content. Select Search to retry.');
                }
            }finally{if(active===controller)more.disabled=false;}
        }
        function reset(){clearTimeout(timer);search();}
        picker.addEventListener('toggle',()=>{if(picker.open&&!loaded)reset();});
        type.addEventListener('change',reset);
        query.addEventListener('input',()=>{clearTimeout(timer);if(active)active.abort();loaded=false;more.hidden=true;showState('Searching published content…');timer=setTimeout(()=>search(),300);});
        query.addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();reset();}});
        editor.querySelector('[data-sm-content-search]').addEventListener('click',reset);
        more.addEventListener('click',()=>{if(more.disabled)return;page++;search(true);});
        if(picker.open)reset();
    });
})();

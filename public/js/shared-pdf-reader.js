// Shared, local PDF.js reader. No third-party viewer or external document URL.
class SharedPdfReader extends HTMLElement {
    static observedAttributes = ['data-source'];
    connectedCallback() {
        if (this.ready) return;
        this.ready = true;
        this.find = name => this.querySelector('[data-pdf-' + name + ']');
        this.panel = this.find('panel');
        this.stage = this.find('stage');
        this.controls = this.find('controls');
        this.status = this.find('status');
        this.native = this.find('native');
        this.fallback = this.find('fallback');
        this.sequence = 0;
        this.renderVersion = 0;
        this.find('open')?.addEventListener('click', () => this.open());
        this.find('close')?.addEventListener('click', () => this.release());
        this.addEventListener('pdf-open', () => this.open());
        this.find('prev').addEventListener('click', () => this.turn(-1));
        this.find('next').addEventListener('click', () => this.turn(1));
        this.find('minus').addEventListener('click', () => this.scale(-25));
        this.find('plus').addEventListener('click', () => this.scale(25));
        this.find('fit').addEventListener('click', () => {this.zoom = 100;this.draw();});
        this.resize = () => {clearTimeout(this.resizeTimer);this.resizeTimer=setTimeout(()=>this.draw(),150);};
        if (this.hasAttribute('data-auto') && this.dataset.source && !this.hidden) this.open();
    }
    attributeChangedCallback(name, old, next) {
        if (!this.ready || old === next) return;
        this.release();
    }
    disconnectedCallback() { if(this.ready) this.release(); }
    expired() { return Number(this.dataset.expires || Infinity) * 1000 <= Date.now(); }
    release() {
        ++this.sequence;
        ++this.renderVersion;
        clearInterval(this.deadline);
        clearTimeout(this.resizeTimer);
        window.removeEventListener('resize',this.resize);
        this.rendering?.cancel();
        this.task?.destroy().catch(()=>{});
        this.task = this.pdf = this.rendering = null;
        this.active = false;
        this.panel.hidden = true;
        this.controls.hidden = true;
        this.stage.hidden = true;
        this.fallback.hidden = true;
        this.fallback.removeAttribute('src');
        this.native.removeAttribute('href');
        this.native.hidden=true;
        const canvas=this.stage.querySelector('canvas');
        canvas.width=canvas.height=1;
        this.find('text').textContent='';
    }
    async open() {
        if (this.active || !this.dataset.source) return;
        this.release();
        this.active=true;
        const sequence=this.sequence;
        this.renderVersion=0;
        this.page=1;this.zoom=100;
        this.panel.hidden=false;
        this.status.hidden=false;
        this.status.textContent='Opening PDF…';
        this.native.hidden=false;
        if (this.expired()) { this.expire(); return; }
        let source;
        try { source=new URL(this.dataset.source,location.href); } catch { this.status.textContent='Document source is unavailable.';return; }
        if(source.origin!==location.origin || !['https:','http:'].includes(source.protocol)) {this.status.textContent='Document source is unavailable.';return;}
        this.native.href=source.href;
        if(this.dataset.expires) this.deadline=setInterval(()=>{if(this.expired()) this.expire();},1000);
        let engine;
        try {
            const root=new URL(this.dataset.pdfRoot,location.href);
            if(root.origin!==location.origin) throw Error('Invalid reader origin');
            engine=await import(new URL('pdf.js',root).href);
            if(sequence!==this.sequence) return;
            engine.GlobalWorkerOptions.workerSrc=new URL('pdf.worker.js',root).href;
            this.task=engine.getDocument({url:source.href,cMapUrl:new URL('cmaps/',root).href,cMapPacked:true,
                standardFontDataUrl:new URL('standard_fonts/',root).href,wasmUrl:new URL('wasm/',root).href,
                iccUrl:new URL('iccs/',root).href,enableXfa:false,isEvalSupported:false});
        } catch {
            // Existing native same-origin reader remains usable when the local bundle is absent.
            if(sequence!==this.sequence) return;
            if(this.expired()){this.expire();return;}
            this.status.textContent='Using your browser’s PDF reader. If it cannot display the document, choose Open PDF.';
            this.fallback.src=source.href;this.fallback.hidden=false;return;
        }
        try {
            const pdf=await this.task.promise;
            if(sequence!==this.sequence) return;
            if(this.expired()) {this.expire();return;}
            this.pdf=pdf;
            this.controls.hidden=false;this.stage.hidden=false;
            window.addEventListener('resize',this.resize);
            await this.draw();
        } catch {
            if(sequence===this.sequence) this.status.textContent='PDF could not be opened. Check access, or use Open PDF.';
        }
    }
    expire() {this.release();this.panel.hidden=false;this.status.hidden=false;this.status.textContent='This assessment has ended. PDF access has expired.';}
    turn(delta) {if(!this.pdf)return;this.page=Math.max(1,Math.min(this.pdf.numPages,this.page+delta));this.stage.scrollTo(0,0);this.draw();}
    scale(delta) {if(!this.pdf)return;this.zoom=Math.max(50,Math.min(250,this.zoom+delta));this.draw();}
    async draw() {
        if(!this.pdf||!this.active)return;
        if(this.expired()){this.expire();return;}
        const version=++this.renderVersion, sequence=this.sequence;
        this.rendering?.cancel();
        this.find('text').textContent='';
        this.find('page').textContent=this.page+' / '+this.pdf.numPages;
        this.find('zoom').textContent=this.zoom+'%';
        this.find('prev').disabled=this.page===1;
        this.find('next').disabled=this.page===this.pdf.numPages;
        this.find('minus').disabled=this.zoom<=50;
        this.find('plus').disabled=this.zoom>=250;
        try {
            const paper=await this.pdf.getPage(this.page);
            if(version!==this.renderVersion||sequence!==this.sequence)return;
            const base=paper.getViewport({scale:1});
            const viewport=paper.getViewport({scale:Math.max(1,Math.min(920,this.stage.clientWidth-24))/base.width*this.zoom/100});
            const density=Math.min(devicePixelRatio||1,2,Math.sqrt(8000000/(viewport.width*viewport.height)));
            const canvas=document.createElement('canvas');
            canvas.width=Math.max(1,Math.floor(viewport.width*density));
            canvas.height=Math.max(1,Math.floor(viewport.height*density));
            canvas.style.width=viewport.width+'px';canvas.style.height=viewport.height+'px';
            canvas.setAttribute('role','img');canvas.setAttribute('aria-label','Page '+this.page+' of '+this.pdf.numPages);
            this.rendering=paper.render({canvas,viewport,transform:[density,0,0,density,0,0]});
            await this.rendering.promise;
            if(version!==this.renderVersion||sequence!==this.sequence)return;
            this.stage.querySelector('canvas').replaceWith(canvas);
            this.status.hidden=true;
            const text=await paper.getTextContent();
            if(version===this.renderVersion&&sequence===this.sequence) this.find('text').textContent=text.items.filter(part=>typeof part.str==='string').map(part=>part.str+(part.hasEOL?'\n':' ')).join('');
        } catch(error) {
            if(version===this.renderVersion&&sequence===this.sequence&&error?.name!=='RenderingCancelledException'){this.status.hidden=false;this.status.textContent='This page could not be rendered.';}
        }
    }
}
customElements.define('lc-pdf-reader',SharedPdfReader);

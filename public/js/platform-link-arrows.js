/* Normalize legacy decorative navigation arrows, not directional controls or authored content.
   Use DOM APIs (no HTML parsing or injection); no changes to URLs or actions. */
(() => {
    'use strict';
    const ns = 'http://www.w3.org/2000/svg';
    const path = 'M9 5H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-5M14 3h7v7M21 3 11 13';
    const marker = /^[\s\u00a0]*[→↗➜➝➔➞➤][\s\u00a0]*$/u;
    const trailing = /[\s\u00a0]+[→↗➜➝➔➞➤][\s\u00a0]*$/u;
    const excluded = '[contenteditable], [role="textbox"], textarea, pre, code, math, svg, .rich-public-content, .lesson-content, .rich-editor, [data-rich-editor], [data-exam-attempt], [data-reader-toolbar], [data-no-link-arrow], [role="tablist"], [role="menu"], [role="menubar"], [role="navigation"][aria-label*="pagination" i], .pagination, [class*="pagination"], [class*="breadcrumb"], [aria-label*="breadcrumb" i], [data-pagination]';
    const allowed = 'a[href]:not([download]):not([aria-haspopup]):not([role="button"]):not([role="tab"]):not([rel~="next"]):not([rel~="prev"]):not([aria-controls])';
    function icon() {
        const svg = document.createElementNS(ns, 'svg');
        for (const [name, value] of Object.entries({
            'class':'lc-link-arrow lc-normalized-link-arrow', 'viewBox':'0 0 24 24',
            'fill':'none', 'stroke':'currentColor', 'stroke-width':'2.2',
            'stroke-linecap':'round', 'stroke-linejoin':'round',
            'aria-hidden':'true', 'focusable':'false', 'data-link-arrow':''
        })) svg.setAttribute(name, value);
        const p = document.createElementNS(ns, 'path');
        p.setAttribute('d', path);
        svg.append(p);
        return svg;
    }
    function lastContent(node) {
        for (let child = node.lastChild; child; child = child.previousSibling) {
            if (child.nodeType === Node.COMMENT_NODE || (child.nodeType === Node.TEXT_NODE && !child.textContent.trim())) continue;
            return child;
        }
        return null;
    }
    function normalize(a) {
        if (!a.matches(allowed) || a.closest(excluded) || a.querySelector('[data-link-arrow]')) return;
        if (/^(?:next|previous|prev|back)(?:\s|$)/i.test((a.getAttribute('aria-label') || a.textContent).trim())) return;
        // Only the terminal marker of a labelled navigation link (including CTA spans).
        let node = lastContent(a);
        while (node instanceof HTMLElement && node.matches('span,strong,b,i,em,small') && !node.matches(excluded) && !marker.test(node.textContent)) node = lastContent(node);
        if (!node) return;
        if (node instanceof HTMLElement && node.matches('span,i') && node.getAttribute('aria-hidden') === 'true' && marker.test(node.textContent)) {
            if (!a.textContent.replace(marker, '').replace(/[→↗➜➝➔➞➤]/gu, '').trim()) return;
            node.replaceWith(icon());
        } else if (node.nodeType === Node.TEXT_NODE && trailing.test(node.textContent)) {
            const label = node.textContent.replace(trailing, '');
            if (!label.trim() && !a.textContent.replace(/[→↗➜➝➔➞➤]/gu, '').trim()) return;
            node.textContent = label + ' ';
            node.after(icon());
        }
    }
    function scan(root) {
        if (root instanceof Element && root.matches(allowed)) normalize(root);
        if (root.querySelectorAll) root.querySelectorAll(allowed).forEach(normalize);
    }
    scan(document);
    // Handle newly rendered cards and search results without rescanning the entire page.
    const pending = new Set();
    let scheduled = false;
    function flush() {
        scheduled = false;
        for (const root of pending) if (root.isConnected) scan(root);
        pending.clear();
    }
    const observer = new MutationObserver(records => {
        for (const record of records) {
            for (const added of record.addedNodes) {
                if (added instanceof Element && !added.matches('[data-link-arrow]')) pending.add(added);
                const parent = added.parentElement?.closest(allowed);
                if (parent) pending.add(parent);
            }
            if (record.type === 'characterData') {
                const parent = record.target.parentElement?.closest(allowed);
                if (parent) pending.add(parent);
            }
        }
        if (pending.size && !scheduled) { scheduled = true; queueMicrotask(flush); }
    });
    observer.observe(document.body, {childList:true,subtree:true,characterData:true});
})();

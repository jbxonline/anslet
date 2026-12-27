// Keep sizing in a URL fragment so ordinary Markdown renderers can still load linked images.
function source(src) {
    const match = src.includes('#') && src.match(/[#&]anslet-width=(\d{1,4})$/);
    return match ? { url: src.slice(0, match.index), width: clamp(Number(match[1])) } : { url: src };
}

const clamp = width => Math.max(32, Math.min(2048, Math.round(width)));

export function imageView(uploadUrl, node, view, getPos) {
    const dom = document.createElement('span');
    const img = document.createElement('img');
    const handle = document.createElement('span');
    dom.className = 'editor-image';
    dom.contentEditable = 'false';
    handle.className = 'image-resize';
    handle.tabIndex = 0;
    handle.setAttribute('role', 'slider');
    handle.setAttribute('aria-label', 'Image width in pixels');
    handle.setAttribute('aria-valuemin', '32');
    handle.setAttribute('aria-valuemax', '2048');
    handle.title = 'Drag or use arrow keys to resize. Double-click to reset.';
    dom.append(img, handle);

    function size(width) {
        dom.style.width = width ? width + 'px' : '';
        const value = width ?? img.naturalWidth;
        handle.setAttribute('aria-valuenow', String(clamp(value)));
        handle.dataset.size = value + ' px';
    }

    function render(next) {
        if (next.type !== node.type) return false;
        node = next;
        const { url, width } = source(node.attrs.src);
        const src = url.replace(/^anslet-image:([a-f0-9]{64})$/, uploadUrl + '/$1');
        img.alt = node.attrs.alt;
        img.title = node.attrs.title;
        img.onload = () => size(width);
        if (img.getAttribute('src') !== src) img.src = src;
        size(width);
        return true;
    }

    function commit(width) {
        const pos = getPos();
        if (pos == null) return;
        const { url } = source(node.attrs.src);
        const src = width ? url + (url.includes('#') ? '&' : '#') + 'anslet-width=' + clamp(width) : url;
        view.dispatch(view.state.tr.setNodeAttribute(pos, 'src', src));
    }

    // A drag previews width only. Commit one undoable transaction when the pointer is released.
    let drag;
    handle.onpointerdown = event => {
        if (event.button !== 0) return;
        event.preventDefault();
        event.stopPropagation();
        handle.setPointerCapture(event.pointerId);
        drag = { x: event.clientX, width: dom.getBoundingClientRect().width };
        dom.classList.add('resizing');
    };
    handle.onpointermove = event => {
        if (drag) size(clamp(drag.width + event.clientX - drag.x));
    };
    handle.onpointerup = event => {
        if (drag && drag.x !== event.clientX) commit(dom.getBoundingClientRect().width);
    };
    handle.onlostpointercapture = () => {
        drag = null;
        dom.classList.remove('resizing');
        size(source(node.attrs.src).width);
    };
    handle.ondblclick = event => {
        event.preventDefault();
        commit();
    };
    handle.onkeydown = event => {
        const direction = { ArrowLeft: -1, ArrowDown: -1, ArrowRight: 1, ArrowUp: 1 }[event.key];
        if (!direction && event.key !== 'Home' && event.key !== 'End') return;
        event.preventDefault();
        const next = dom.getBoundingClientRect().width + direction * (event.shiftKey ? 1 : 10);
        commit(event.key === 'Home' ? 32 : event.key === 'End' ? 2048 : next);
    };
    render(node);
    return {
        dom, update: render,
        stopEvent: event => event.target === handle,
        ignoreMutation: () => true,
    };
}

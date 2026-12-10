// Presentation only: no network calls, persistent data, or media replacement.
document.querySelectorAll('[data-lesson-player]').forEach((player) => {
    const tools = player.querySelector('[data-player-tools]');
    const outlineButton = player.querySelector('[data-outline-toggle]');
    const focusButton = player.querySelector('[data-focus-toggle]');
    const label = player.querySelector('[data-outline-label]');
    const outline = player.querySelector('#course-outline');
    const information = player.querySelector('#lesson-information');
    if (!tools || !outlineButton || !focusButton || !label || !outline || !information) return;
    let collapsed = false;
    let focused = false;
    const render = () => {
        const hidden = focused || collapsed;
        outline.hidden = hidden;
        information.hidden = focused;
        player.dataset.outlineHidden = String(hidden);
        outlineButton.setAttribute('aria-expanded', String(!hidden));
        label.textContent = hidden ? outlineButton.dataset.showLabel : outlineButton.dataset.hideLabel;
        focusButton.setAttribute('aria-pressed', String(focused));
    };
    outlineButton.addEventListener('click', () => {
        if (focused) { focused = false; collapsed = false; } else { collapsed = !collapsed; }
        render();
    });
    focusButton.addEventListener('click', () => { focused = !focused; render(); });
    player.querySelectorAll('[data-outline-jump]').forEach((jump) => {
        jump.addEventListener('click', () => {
            focused = false; collapsed = false; render();
            outline.querySelector('#outline-title')?.focus({ preventScroll: true });
        });
    });
    // Without JavaScript the curriculum, tabs and native navigation stay visible.
    render();
    tools.hidden = false;
});

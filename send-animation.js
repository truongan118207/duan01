document.addEventListener('submit', event => {
    const form = event.target;
    const button = event.submitter;

    if (!(form instanceof HTMLFormElement) || !button || !button.matches('.btn-submit')) return;
    if (button.dataset.sending === 'true') {
        event.preventDefault();
        return;
    }

    event.preventDefault();
    button.dataset.sending = 'true';
    button.disabled = true;

    const plane = document.createElement('span');
    plane.className = 'send-flight-plane';
    plane.setAttribute('aria-hidden', 'true');
    plane.innerHTML = '<svg viewBox="0 0 24 24" focusable="false"><path d="M2.01 21 23 12 2.01 3 2 10l15 2-15 2z"/></svg>';

    const buttonRect = button.getBoundingClientRect();
    plane.style.left = (buttonRect.left + buttonRect.width / 2) + 'px';
    plane.style.top = (buttonRect.top + buttonRect.height / 2) + 'px';
    document.body.appendChild(plane);

    const submitForm = () => HTMLFormElement.prototype.submit.call(form);
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches || !plane.animate) {
        plane.remove();
        submitForm();
        return;
    }

    const flightPath = [
        { transform: 'translate(-50%, -50%) scale(0.7) rotate(-8deg)', opacity: 0 },
        { transform: 'translate(-50%, -50%) scale(1) rotate(-8deg)', opacity: 1, offset: 0.15 },
        { transform: 'translate(calc(-50% + 45vw), calc(-50% - 45vh)) scale(1.15) rotate(12deg)', opacity: 0.9, offset: 0.72 },
        { transform: 'translate(calc(-50% + 100vw), calc(-50% - 100vh)) scale(0.65) rotate(25deg)', opacity: 0, offset: 1 }
    ];
    const flightOptions = {
        duration: 850,
        easing: 'cubic-bezier(0.2, 0.7, 0.25, 1)'
    };

    const animation = plane.animate(flightPath, flightOptions);
    animation.onfinish = submitForm;
    animation.oncancel = submitForm;
});

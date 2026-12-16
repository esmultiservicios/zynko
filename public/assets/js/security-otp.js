(() => {
    for (const control of document.querySelectorAll('.security-otp-input')) {
        const input = control.querySelector('input');
        const cells = control.querySelectorAll('.security-otp-slots span');
        const render = () => {
            cells.forEach((cell, index) => { cell.textContent = input.value[index] || '–'; });
        };
        input.addEventListener('input', render);
        control.classList.add('is-enhanced');
        render();
    }
    for (const button of document.querySelectorAll('[data-otp-wait]')) {
        const deadline = Date.now() + Number(button.dataset.otpWait) * 1000;
        const counter = button.querySelector('[data-otp-counter]');
        function tick() {
            const remaining = Math.max(0, Math.ceil((deadline - Date.now()) / 1000));
            const minutes = String(Math.floor(remaining / 60)).padStart(2, '0');
            const seconds = String(remaining % 60).padStart(2, '0');
            if (counter) counter.textContent = remaining ? minutes + ':' + seconds : '';
            button.disabled = remaining > 0;
            if (remaining) window.setTimeout(tick, 250);
        }
        tick();
    }
})();

import { bindChoices, onSwipe, reducedMotion } from './public-motion';

const showcase = document.querySelector('#signature');
if (showcase) {
    const flavors = showcase.querySelector('[data-flavors]');
    const buttons = [...flavors.querySelectorAll('button')];
    const drinks = [...showcase.querySelectorAll('.signature-drink')];
    const stages = drinks.map(drink => drink.querySelector('.drink-stage'));
    let current = 0;
    let exit;

    function select(index, direction = Math.sign(index - current)) {
        if (index === current) return;
        const previous = drinks[current];
        const outgoing = stages[current];
        const incoming = stages[index].querySelector('.drink-product');
        current = index;
        buttons.forEach((button, i) => button.setAttribute('aria-pressed', String(i === index)));

        if (exit) {
            exit.onfinish = null;
            exit.cancel();
        }
        drinks.forEach((drink, i) => {
            drink.classList.remove('leaving');
            drink.removeAttribute('aria-hidden');
            drink.hidden = i !== index;
        });
        if (reducedMotion.matches || !incoming.animate) return;

        // Keep the outgoing photo and its tint visible during the swap.
        previous.hidden = false;
        previous.classList.add('leaving');
        previous.setAttribute('aria-hidden', 'true');
        exit = outgoing.animate([
            { opacity: 1, transform: 'none' },
            { opacity: 0, transform: `translate(${-34 * direction}px, 8px) rotate(${-3.5 * direction}deg) scale(.93)` },
        ], { duration: 290, easing: 'ease-out' });
        exit.onfinish = () => {
            previous.classList.remove('leaving');
            previous.hidden = true;
        };
        incoming.getAnimations().forEach(animation => animation.cancel());
        incoming.animate([
            { opacity: 0, transform: `translate(${42 * direction}px, 10px) rotate(${4 * direction}deg) scale(.93)` },
            { opacity: 1, transform: 'none' },
        ], { duration: 560, easing: 'cubic-bezier(.22,1,.36,1)' });
    }

    bindChoices(flavors, select);
    drinks.forEach((drink, i) => drink.hidden = i !== current);
    showcase.classList.add('interactive');
    onSwipe(showcase, offset => select((current + offset + drinks.length) % drinks.length, offset));

    let visible = false;
    function syncFloat() {
        showcase.classList.toggle('is-floating', visible && !document.hidden && !reducedMotion.matches);
    }
    if ('IntersectionObserver' in window) {
        const observer = new IntersectionObserver(entries => {
            for (const entry of entries) {
                if (entry.target !== stages[current]) continue;
                visible = entry.isIntersecting;
                if (visible) {
                    // Load the remaining cutouts before the first swipe.
                    stages.forEach(stage => stage.querySelector('img').loading = 'eager');
                }
                syncFloat();
            }
        });
        stages.forEach(stage => observer.observe(stage));
    }
    document.addEventListener('visibilitychange', syncFloat);
    reducedMotion.addEventListener('change', syncFloat);

    const finePointer = matchMedia('(hover: hover) and (pointer: fine)');
    stages.forEach(stage => {
        stage.addEventListener('pointermove', event => {
            if (!finePointer.matches || reducedMotion.matches || event.pointerType !== 'mouse') return;
            const rect = stage.getBoundingClientRect();
            const x = (event.clientX - rect.left) / rect.width - .5;
            const y = (event.clientY - rect.top) / rect.height - .5;
            stage.style.setProperty('--shift-x', `${x * 14}px`);
            stage.style.setProperty('--shift-y', `${y * 10}px`);
            stage.style.setProperty('--tilt', `${x * 2}deg`);
        });
        stage.addEventListener('pointerleave', () => {
            stage.style.removeProperty('--shift-x');
            stage.style.removeProperty('--shift-y');
            stage.style.removeProperty('--tilt');
        });
    });
}

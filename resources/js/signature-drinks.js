import { bindChoices, onSwipe, reducedMotion } from './public-motion';

const showcase = document.querySelector('#signature');
if (showcase) {
    const flavors = showcase.querySelector('[data-flavors]');
    const buttons = [...flavors.querySelectorAll('button')];
    const drinks = [...showcase.querySelectorAll('.signature-drink')];
    let current = 0;
    let exit;

    function select(index) {
        if (index === current) return;
        const previous = drinks[current];
        const next = drinks[index];
        const direction = index > current ? 1 : -1;
        current = index;
        buttons.forEach((button, i) => button.setAttribute('aria-pressed', String(i === index)));

        if (exit) {
            exit.onfinish = null;
            exit.cancel();
        }
        drinks.forEach(drink => {
            drink.classList.remove('leaving');
            drink.removeAttribute('aria-hidden');
            drink.hidden = drink !== next;
        });
        if (reducedMotion.matches || !next.animate) return;

        const outgoing = previous.querySelector('img');
        const incoming = next.querySelector('img');
        for (const photo of [outgoing, incoming]) {
            photo.getAnimations().forEach(animation => animation.cancel());
        }
        // Only the previous photo stays visible during the short crossfade.
        previous.hidden = false;
        previous.classList.add('leaving');
        previous.setAttribute('aria-hidden', 'true');
        exit = outgoing.animate([
            { opacity: 1 }, { opacity: 0, transform: 'translateX(' + (-12 * direction) + 'px)' },
        ], { duration: 160, easing: 'ease-out' });
        exit.onfinish = () => {
            previous.classList.remove('leaving');
            previous.hidden = true;
        };
        incoming.animate([
            { opacity: 0, transform: 'translateX(' + (18 * direction) + 'px)' },
            { opacity: 1, transform: 'none' },
        ], { duration: 390, easing: 'cubic-bezier(.22,1,.36,1)' });
    }

    bindChoices(flavors, select);
    drinks.forEach((drink, i) => drink.hidden = i !== current);
    showcase.classList.add('interactive');
    onSwipe(showcase, offset => select((current + offset + drinks.length) % drinks.length));
}

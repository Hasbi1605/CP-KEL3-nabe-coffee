import { onSwipe } from './public-motion';

const dialog = document.querySelector('#gallery-viewer');
if (dialog?.showModal) {
    const links = [...document.querySelectorAll('[data-photo]')];
    const openAll = document.querySelector('[data-gallery-open]');
    const image = dialog.querySelector('img');
    const caption = dialog.querySelector('p');
    let index;
    let trigger;

    function show(position) {
        index = (position + links.length) % links.length;
        const link = links[index];
        image.style.visibility = 'hidden';
        image.onload = () => image.style.visibility = 'visible';
        image.onerror = () => caption.textContent = 'Foto belum bisa dimuat. Coba foto lainnya.';
        image.src = link.href;
        image.alt = link.dataset.photo;
        caption.textContent = (index + 1) + ' dari ' + links.length + ' · ' + image.alt;
    }

    function open(button, position) {
        trigger = button;
        show(position);
        dialog.showModal();
    }

    links.forEach((link, i) => {
        link.hidden = !link.querySelector('img');
        link.addEventListener('click', event => {
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            open(link, i);
        });
    });
    openAll.hidden = false;
    openAll.addEventListener('click', () => open(openAll, 0));
    dialog.querySelector('[autofocus]').addEventListener('click', () => dialog.close());
    dialog.querySelectorAll('[data-offset]').forEach(button => {
        button.addEventListener('click', () => show(index + Number(button.dataset.offset)));
    });
    dialog.addEventListener('keydown', event => {
        if (event.key === 'ArrowLeft') show(index - 1);
        if (event.key === 'ArrowRight') show(index + 1);
    });
    dialog.addEventListener('close', () => trigger.focus({ preventScroll: true }));
    onSwipe(image, offset => show(index + offset));
}

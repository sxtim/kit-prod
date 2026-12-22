export default function initSort() {
    document.querySelectorAll('[data-sort]').forEach(item => {
        item.addEventListener('click', () => {
            const url = new URL(window.location.href);
            url.searchParams.set('order', item.dataset.sort);
            window.location.href = url.href;
        });
    });
}

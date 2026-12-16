import Masonry from 'masonry-layout';

const grid = document.getElementById('dashboard-grid');

if (grid && 'ResizeObserver' in window) {
    const masonry = new Masonry(grid, {
        percentPosition: true,
        transitionDuration: 0,
        initLayout: false,
        resize: false,
    });

    // Les colonnes changent de taille au redimensionnement et au chargement des niveaux Xerox.
    const observer = new ResizeObserver(() => masonry.layout());
    for (const column of grid.children) observer.observe(column);
}

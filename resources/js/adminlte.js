import * as bootstrap from 'bootstrap';
import 'admin-lte';
import DataTable from 'datatables.net';
import 'datatables.net-bs5';

window.DataTable = DataTable;

// Script classic di Blade (modal picker dll) memakai global bootstrap;
// bundle ESM tidak memasangnya sendiri sehingga perlu diekspos manual.
window.bootstrap = bootstrap;

import { OverlayScrollbars } from 'overlayscrollbars';

// Scrollbar styling for the AdminLTE sidebar (see the official theme).
document.addEventListener('DOMContentLoaded', () => {
    const sidebarWrapper = document.querySelector('.sidebar-wrapper');

    if (sidebarWrapper && window.innerWidth > 992) {
        OverlayScrollbars(sidebarWrapper, {
            scrollbars: {
                theme: 'os-theme-light',
                autoHide: 'leave',
                clickScroll: true,
            },
        });
    }
});

/**
 * assets/js/main.js
 * Global interactions for the Fish Growth System
 */

document.addEventListener('DOMContentLoaded', function () {

    // ---------- Sidebar toggle (mobile) ----------
    const sidebar = document.getElementById('sidebar');
    const backdrop = document.getElementById('sidebarBackdrop');
    const toggleBtn = document.getElementById('sidebarToggle');

    if (toggleBtn && sidebar) {
        toggleBtn.addEventListener('click', function () {
            sidebar.classList.toggle('open');
            if (backdrop) backdrop.classList.toggle('show');
        });
    }

    if (backdrop && sidebar) {
        backdrop.addEventListener('click', function () {
            sidebar.classList.remove('open');
            backdrop.classList.remove('show');
        });
    }

    // ---------- Auto-dismiss flash alerts ----------
    const autoAlerts = document.querySelectorAll('.alert-auto');
    autoAlerts.forEach(function (alert) {
        setTimeout(function () {
            if (window.bootstrap) {
                const instance = bootstrap.Alert.getOrCreateInstance(alert);
                instance.close();
            }
        }, 5000);
    });

    // ---------- Confirm delete ----------
    document.addEventListener('click', function (e) {
        const target = e.target.closest('.confirm-delete');
        if (target) {
            if (!confirm('Are you sure you want to delete this? This action cannot be undone.')) {
                e.preventDefault();
            }
        }
    });

    // ---------- Bootstrap tooltips ----------
    const tooltipList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
    tooltipList.forEach(function (el) {
        new bootstrap.Tooltip(el);
    });
});
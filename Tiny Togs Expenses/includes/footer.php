<?php
/**
 * Tiny Togs - Shop Expense Management System
 * Shared Footer Component
 */
?>
    </div>
</main>

<?php if (is_authenticated()): ?>
<footer class="tte-footer mt-auto">
    <div class="container-fluid px-3 px-md-4 d-flex flex-column flex-sm-row justify-content-between align-items-center gap-2">
        <div class="d-flex align-items-center gap-2 text-muted">
            <span>&copy; <?= date('Y') ?> <strong class="text-dark fw-semibold">Tiny Togs</strong></span>
            <span>&middot;</span>
            <span>v<?= e(APP_VERSION) ?></span>
        </div>

        <a href="https://www.trycurtiss.com" target="_blank" rel="noopener noreferrer" class="tte-curtiss-pill">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                <path d="M12 2L2 7L12 12L22 7L12 2Z" fill="#0f172a"/>
                <path d="M2 12L12 17L22 12" stroke="#0f172a" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                <path d="M2 17L12 22L22 17" stroke="#6366f1" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
            <span>Designed &amp; Developed with <strong class="text-dark">CURTISS</strong></span>
            <span class="text-muted">&middot;</span>
            <span class="fw-semibold text-dark">www.trycurtiss.com</span>
            <i class="bi bi-arrow-up-right text-muted" style="font-size: 0.7rem;"></i>
        </a>
    </div>
</footer>
<?php endif; ?>

<!-- Bootstrap 5 Bundle with Popper -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
<!-- Mobile Sidebar Toggle -->
<script>
document.addEventListener('DOMContentLoaded', function () {
    const toggleBtn = document.getElementById('tteMobileSidebarToggle');
    const sidebar = document.getElementById('tteSidebar');
    const backdrop = document.getElementById('tteSidebarBackdrop');
    if (toggleBtn && sidebar && backdrop) {
        const closeMenu = () => {
            sidebar.classList.remove('show');
            backdrop.classList.remove('show');
        };
        toggleBtn.addEventListener('click', () => {
            sidebar.classList.toggle('show');
            backdrop.classList.toggle('show');
        });
        backdrop.addEventListener('click', closeMenu);
    }
});
</script>
<!-- Application Script -->
<script src="<?= e(BASE_URL) ?>/assets/js/app.js?v=<?= APP_VERSION ?>"></script>
</body>
</html>

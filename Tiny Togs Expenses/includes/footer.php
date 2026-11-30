<?php
/**
 * Tiny Togs - Shop Expense Management System
 * Shared Footer Component
 */
?>
    </div>
</main>

<?php 
// Render floating bottom navigation for authenticated users
if (is_authenticated()) {
    require __DIR__ . '/bottom_nav.php';
}
?>

<?php if (is_authenticated()): ?>
<footer class="tte-footer mt-auto py-3">
    <div class="container-fluid px-3 px-md-4 d-flex flex-column flex-md-row justify-content-between align-items-center gap-3">
        <div>
            <span>&copy; <?= date('Y') ?> <strong>Tiny Togs</strong> — <?= e(APP_NAME) ?></span>
        </div>
        <div>
            <a href="https://www.trycurtiss.com" target="_blank" rel="noopener noreferrer" class="badge bg-white text-dark border shadow-sm py-2 px-3 text-decoration-none rounded-pill d-inline-flex align-items-center gap-2" style="font-size: 0.82rem; transition: transform 0.2s;" onmouseover="this.style.transform='translateY(-2px)'" onmouseout="this.style.transform='none'">
                <i class="bi bi-layers-fill text-primary"></i>
                <span>Designed &amp; Developed with <strong>CURTISS</strong> &bull; <span class="fw-semibold">www.trycurtiss.com</span></span>
                <i class="bi bi-box-arrow-up-right text-muted" style="font-size: 0.72rem;"></i>
            </a>
        </div>
        <div class="text-muted small">
            <span>Version <?= e(APP_VERSION) ?></span>
        </div>
    </div>
</footer>
<?php endif; ?>

<!-- Bootstrap 5 Bundle with Popper -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
<!-- Application Script -->
<script src="<?= e(BASE_URL) ?>/assets/js/app.js?v=<?= APP_VERSION ?>"></script>
</body>
</html>

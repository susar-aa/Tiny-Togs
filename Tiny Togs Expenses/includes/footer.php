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
    <div class="container-fluid px-3 px-md-4 d-flex flex-column flex-sm-row justify-content-between align-items-center gap-2">
        <div>
            <span>&copy; <?= date('Y') ?> <strong>Tiny Togs</strong> — <?= e(APP_NAME) ?></span>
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

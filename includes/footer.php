<?php
/**
 * EduSync Global Layout Footer
 */
?>
<?php if (isLoggedIn()): ?>
        </main>
        <footer class="py-3 px-4 bg-white border-top text-center text-muted small">
            <div class="d-flex flex-column flex-sm-row justify-content-between align-items-center gap-2">
                <div>&copy; 2026 <strong>EduSync</strong> &bull; Integrated Smart Academic Management System</div>
                <div class="d-flex gap-3">
                    <span class="text-success"><i class="bi bi-shield-check me-1"></i>Secure GPS & Dynamic QR</span>
                    <span>Version 2.4.0</span>
                </div>
            </div>
        </footer>
    </div>
</div>
<?php endif; ?>

<!-- Bootstrap 5 Bundle JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<!-- EduSync Global App JS -->
<script src="/edu/assets/js/app.js"></script>

</body>
</html>

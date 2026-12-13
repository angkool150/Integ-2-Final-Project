<?php
declare(strict_types=1);

$isAppLayout = (($layout ?? 'app') === 'app' && current_user() !== null);
?>
<?php if ($isAppLayout): ?>
        </main>
    </div>
</div>
</div>
<?php endif; ?>

<!-- Reusable Modal Dialog -->
<div class="modal-overlay is-hidden" id="abisoModal" role="dialog" aria-modal="true" aria-labelledby="abisoModalTitle">
    <div class="modal-card">
        <div class="modal-header">
            <h3 class="modal-title" id="abisoModalTitle"></h3>
            <button type="button" class="icon-btn" id="abisoModalClose" aria-label="Close dialog">&times;</button>
        </div>
        <div class="modal-body" id="abisoModalBody"></div>
        <div class="modal-footer is-hidden" id="abisoModalFooter"></div>
    </div>
</div>

<!-- Toast Container -->
<div class="toast-container" id="toastContainer" aria-live="polite" aria-atomic="true"></div>

<script src="<?= e(base_url('assets/js/app.js')) ?>"></script>
<?php if (!empty($extraScript)): ?>
    <?= $extraScript ?>
<?php endif; ?>
</body>
</html>

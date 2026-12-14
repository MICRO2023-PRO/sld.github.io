<dialog id="confirmation" aria-labelledby="confirm-title" aria-describedby="confirm-detail">
    <div class="confirm-body">
        <span class="confirm-icon"><?= icon('circle-help') . icon('triangle-alert') ?></span>
        <button type="button" class="plain dismiss" aria-label="Close" data-dismiss><?= icon('x') ?></button>
        <h2 id="confirm-title"></h2>
        <p id="confirm-detail"></p>
    </div>
    <div class="confirm-actions">
        <button type="button" class="light" data-dismiss autofocus>Go Back</button>
        <button type="button" data-accept></button>
    </div>
</dialog>

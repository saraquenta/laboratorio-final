<form class="chat-entrada" data-chat="form" autocomplete="off">
    <div class="input-group">
        <label class="btn btn-outline-secondary mb-0" title="Adjuntar foto de una placa">
            <i class="bi bi-camera"></i><input type="file" accept="image/*" capture="environment" class="d-none" data-chat="imagen">
        </label>
        <input type="text" class="form-control" placeholder="Ej.: llévame a M3 · ¿pasó la 57O5KUE?" maxlength="1000" data-chat="texto">
        <button class="btn btn-primary" type="submit"><i class="bi bi-send"></i></button>
    </div>
    <div class="small text-secondary mt-1" data-chat="nombre-imagen"></div>
</form>

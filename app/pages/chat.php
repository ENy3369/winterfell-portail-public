<?php
layout_start('Chat', ['class' => 'chatpage']); ?>
<h1 class="sr">Chat</h1>
<div id="chat" class="chat" data-admin="<?= is_admin() ? 1 : 0 ?>" role="log" tabindex="0" aria-label="Messages"><p class="muted" data-loading>Chargement des messages…</p></div>
<form id="chatform" class="composer">
  <label class="sr" for="msg">Message</label><textarea id="msg" name="message" rows="1" maxlength="4000" placeholder="Écrire un message"></textarea>
  <label class="btn file">Photo ou vidéo<input type="file" name="image" accept="image/*,video/mp4,video/webm,video/quicktime" data-max="<?= (int) config('max_upload') ?>"></label>
  <button class="btn primary">Envoyer</button>
  <p class="hint" role="status"></p>
</form>
<?php layout_end();

<?php
layout_start('Minecraft'); ?>
<h1>Minecraft</h1>
<div class="cols even">
  <section class="panel"><h2>Constitution de Winterfell City</h2><p>Les lois de la ville, à lire avant de plaider l'ignorance.</p><a class="btn primary" href="/media/doc/constitution" target="_blank">Lire la constitution (PDF)</a></section>
  <section class="panel"><h2>Mandats</h2><p>Vérifie un mandat avec son code avant d'ouvrir ta porte.</p>
    <form action="/minecraft/mandats" class="row"><label class="grow">Code du mandat<input name="code" required></label><button class="btn">Vérifier</button></form>
    <?php if (has_badge('Conseil') || is_admin()): ?><p><a href="/minecraft/mandats">Émettre et gérer les mandats</a></p><?php endif; ?></section>
</div>
<?php layout_end();

<?php
// Somente a projeção segura, nunca os payloads JSON, chega à apresentação.
$treatmentEvents=$treatmentEvents??\Cogran\Services\TrilhaTratamento::present($events??[],['limited'=>$limited??false,'money'=>$money??false]);
?>
<section class="card m4-card"><h2>Trilha de tratamento</h2>
<?php if(!$treatmentEvents): ?><p>Nenhum evento de tratamento registrado.</p><?php else: ?>
<ol class="m4-events"><?php foreach($treatmentEvents as $treatmentEvent): ?><li data-event-action="<?= $e($treatmentEvent['action']) ?>">
<strong><?= $e($treatmentEvent['title']) ?></strong>
<span><?= $e($treatmentEvent['date']) ?> · <?= $e($treatmentEvent['actor']) ?></span>
<small>Evento #<?= $e((string)$treatmentEvent['id']) ?></small>
<?php foreach($treatmentEvent['groups'] as $group): ?><details><summary><?= $e($group['label']) ?></summary>
<dl class="m4-facts"><?php foreach($group['rows'] as $field): ?><div><dt><?= $e($field['label']) ?></dt><dd><?= $e($field['value']) ?></dd></div><?php endforeach; ?></dl>
</details><?php endforeach; ?>
<?php foreach($treatmentEvent['warnings'] as $warning): ?><p><?= $e($warning) ?></p><?php endforeach; ?>
</li><?php endforeach; ?></ol><?php endif; ?></section>

<?php /** @var Filter $f @var array $countries @var array $regions @var array $cities @var array $isps @var array $languages @var array $timezones @var array $types @var array $frequency */ ?>
<div class="grid">
  <?= card_open('Countries') ?>
  <?= chart_bars(array_map(static function ($r) { return ['label' => $r['label'], 'value' => $r['visitors'], 'r' => $r]; }, $countries), 'Visitors', 'fmt_int', null, static function ($row) { return $row === null ? 'Sessions' : fmt_int($row['r']['sessions']); }) ?>
  <?= card_close() ?>
  <?= card_open('Cities') ?>
  <?= chart_bars(array_map(static function ($r) { return ['label' => $r['label'], 'value' => $r['visitors'], 'r' => $r]; }, $cities), 'Visitors', 'fmt_int', null, static function ($row) { return $row === null ? 'Sessions' : fmt_int($row['r']['sessions']); }) ?>
  <?= card_close() ?>
  <?= card_open('Regions') ?>
  <?= breakdown_bars($regions, $f, null, 'visitors') ?>
  <?= card_close() ?>
  <?= card_open('Networks / ISPs', 'Useful to spot companies and universities') ?>
  <?= breakdown_bars($isps, $f, null, 'visitors') ?>
  <?= card_close() ?>
  <?= card_open('Browser languages') ?>
  <?= breakdown_bars($languages, $f, null, 'visitors') ?>
  <?= card_close() ?>
  <?= card_open('Device time zones') ?>
  <?= breakdown_bars($timezones, $f, null, 'visitors') ?>
  <?= card_close() ?>
  <?= card_open('New vs returning sessions') ?>
  <?= breakdown_bars($types, $f, null) ?>
  <?= card_close() ?>
  <?= card_open('Visit frequency', 'Lifetime visits of the visitors seen in this period') ?>
  <?= chart_bars(array_map(static function ($r) { return ['label' => $r['label'], 'value' => $r['visitors']]; }, $frequency), 'Visitors') ?>
  <?= card_close() ?>
</div>

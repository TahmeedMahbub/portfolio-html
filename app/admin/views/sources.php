<?php /** @var Filter $f @var array $channels @var array $sources @var array $referrers @var array $campaigns @var array $mediums @var array $refs @var array $landing @var array $inapp */ ?>
<div class="grid">
  <?= card_open('Channels', 'Sessions by how visitors arrived. Click a row to see its sessions.') ?>
  <?= breakdown_bars($channels, $f, 'channel', 'sessions', 'channel_label') ?>
  <?= card_close() ?>
  <?= card_open('Sources') ?>
  <?= breakdown_bars($sources, $f, 'source') ?>
  <?= card_close() ?>
  <?= card_open('Referring sites', 'Hostnames from the HTTP referrer') ?>
  <?= breakdown_bars($referrers, $f, null) ?>
  <?= card_close() ?>
  <?= card_open('Campaigns', 'utm_campaign') ?>
  <?= breakdown_bars($campaigns, $f, 'campaign') ?>
  <?= card_close() ?>
  <?= card_open('Campaign mediums', 'utm_medium') ?>
  <?= breakdown_bars($mediums, $f, null) ?>
  <?= card_close() ?>
  <?= card_open('Link tags', 'From ?ref=, ?src= or ?source= in the URL, e.g. ' . h(app_url('/')) . '?ref=cv') ?>
  <?= breakdown_bars($refs, $f, null) ?>
  <?= card_close() ?>
  <?= card_open('Landing pages') ?>
  <?= breakdown_bars($landing, $f, 'landing') ?>
  <?= card_close() ?>
  <?= card_open('In-app browsers', 'Visits opened inside another app (these often hide the referrer)') ?>
  <?= breakdown_bars($inapp, $f, null) ?>
  <?= card_close() ?>
</div>

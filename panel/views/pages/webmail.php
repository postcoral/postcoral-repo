<?php
// The Webmail sidebar link always opens webmail_url() directly in a new tab;
// this view is only reached if someone types /webmail into the address bar.
?>
<meta http-equiv="refresh" content="0; url=<?= h(webmail_url()) ?>">
<div class="card stack"><p><?= h(t('Opening webmail…')) ?></p><p><a class="btn primary" href="<?= h(webmail_url()) ?>" target="_blank" rel="noopener"><?= h(t('Open webmail')) ?></a></p></div>

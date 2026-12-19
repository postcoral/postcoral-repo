<div id="twofa" class="stack">
  <button type="button" class="btn primary" data-action="totpStart"><?= h(t('Set up 2FA now')) ?></button>
  <div id="totp-setup" class="stack" hidden>
    <p><b>1.</b> <?= h(t('Scan this QR code with Google Authenticator, Microsoft Authenticator or Aegis.')) ?></p>
    <div class="row wrap"><div id="totp-qr" class="qr"></div><div><div class="muted"><?= h(t('Or type this key:')) ?></div><code id="totp-secret" dir="ltr"></code></div></div>
    <form data-form="totpConfirm" class="stack">
      <label><b>2.</b> <?= h(t('Enter the 6-digit code shown in the app')) ?><input name="code" class="code" inputmode="numeric" maxlength="7" required autocomplete="one-time-code" dir="ltr"></label>
      <button class="btn primary"><?= h(t('Turn on 2FA')) ?></button>
    </form>
  </div>
  <div id="totp-done" class="stack" hidden>
    <p><b><?= h(t('2FA is on. Save these backup codes now. Each one works once and they are not shown again.')) ?></b></p>
    <pre id="totp-codes" dir="ltr"></pre>
    <button type="button" class="btn primary" data-action="reload"><?= h(t('I saved them, continue')) ?></button>
  </div>
</div>

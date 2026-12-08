<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/views/layout.php';
enforce_ip_allowlist();

if (current_user()) { header('Location: /index.php'); exit; }

$error = '';
$step = 'password';
$pending = $_SESSION['pending'] ?? null;
if ($pending && time() - $pending['at'] > 300) { unset($_SESSION['pending']); $pending = null; }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) {
        $error = t('Session expired. Please try again.');
    } elseif (isset($_POST['cancel'])) {
        unset($_SESSION['pending']);
        $pending = null;
    } elseif (isset($_POST['code']) && $pending) {
        $user = q('SELECT * FROM panel_users WHERE id = ? AND active = TRUE', [$pending['id']])->fetch();
        $code = trim((string)$_POST['code']);
        $recentCodeFails = $user ? failed_count('LOWER(username) = LOWER(?)', [$user['username']]) : 0;
        if (!$user || login_locked($user['username']) || $recentCodeFails >= 20) {
            $error = t('Too many wrong attempts. Please wait 1 hour.');
            unset($_SESSION['pending']);
            $pending = null;
        } else {
            $ok = false;
            $step6 = totp_verify(decrypt_secret($user['totp_secret']), $code, (int)$user['totp_last_step']);
            if ($step6 !== null) {
                // The condition on totp_last_step stops the same code being used twice
                $ok = q('UPDATE panel_users SET totp_last_step = ? WHERE id = ? AND totp_last_step < ?', [$step6, (int)$user['id'], $step6])->rowCount() === 1;
            } else {
                $left = backup_use(json_decode($user['totp_backup'], true) ?: [], $code);
                if ($left !== null) {
                    $ok = q('UPDATE panel_users SET totp_backup = ? WHERE id = ? AND totp_backup = ?', [json_encode($left), (int)$user['id'], $user['totp_backup']])->rowCount() === 1;
                }
            }
            if ($ok) {
                if (!empty($_POST['trust'])) trust_device((int)$user['id']);
                complete_login($user);
                header('Location: /index.php');
                exit;
            }
            record_attempt($user['username'], 'failed');
            $error = t('Wrong code. Please try again.');
        }
    } elseif (isset($_POST['username'])) {
        $username = trim((string)$_POST['username']);
        $password = (string)($_POST['password'] ?? '');
        $user = q('SELECT * FROM panel_users WHERE (username = ? OR email = ?) AND active = TRUE LIMIT 1', [$username, $username])->fetch();
        $name = $user['username'] ?? $username;
        if (login_locked($name)) {
            $error = t('Too many wrong attempts. Please wait 1 hour.');
            record_attempt($name, 'blocked');
        } else {
            // Always verify a hash so unknown usernames take the same time
            $hash = $user['password_hash'] ?? '$2y$10$usesomesillystringforsalt$';
            if (password_verify($password, $hash) && $user) {
                if ($user['totp_enabled'] && !device_is_trusted((int)$user['id'])) {
                    session_regenerate_id(true);
                    $_SESSION['pending'] = $pending = ['id' => (int)$user['id'], 'at' => time()];
                } else {
                    complete_login($user);
                    header('Location: /index.php');
                    exit;
                }
            } else {
                record_attempt($name, 'failed');
                $error = t('Wrong username or password.');
            }
        }
    }
}
if ($pending) $step = 'code';
$s = settings();
page_head(t('Sign in'), 'auth');
?>
<div class="auth-top"><?php view_switches(); ?></div>
<main class="auth-card card">
  <img src="<?= h(logo_url()) ?>" alt="" width="68" height="68">
  <?php if ($step === 'password'): ?>
    <h1><?= h($s['app_name']) ?></h1>
    <p class="muted"><?= h($s['app_tagline']) ?></p>
  <?php else: ?>
    <h1><?= h(t('Two-step verification')) ?></h1>
    <p class="muted"><?= h(t('Enter the 6-digit code from your authenticator app, or a backup code.')) ?></p>
  <?php endif; ?>
  <?php if ($error): ?><div class="alert" role="alert"><?= h($error) ?></div><?php endif; ?>
  <form method="post" class="stack">
    <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
    <?php if ($step === 'password'): ?>
      <label><?= h(t('Username or email')) ?><input name="username" required autofocus autocomplete="username"></label>
      <label><?= h(t('Password')) ?><input name="password" type="password" required autocomplete="current-password"></label>
      <button class="btn primary wide"><?= h(t('Sign in')) ?></button>
    <?php else: ?>
      <label><?= h(t('Verification code')) ?><input name="code" class="code" required autofocus autocomplete="one-time-code" inputmode="text" maxlength="9" dir="ltr"></label>
      <label class="check"><input type="checkbox" name="trust" value="1"> <?= h(t('Trust this device for 30 days')) ?></label>
      <button class="btn primary wide"><?= h(t('Verify and sign in')) ?></button>
      <button class="link" name="cancel" value="1" formnovalidate><?= h(t('Back')) ?></button>
    <?php endif; ?>
  </form>
  <a class="link" href="<?= h(webmail_url()) ?>" rel="noopener"><?= h(t('Open webmail')) ?> ↗</a>
</main>
<?php page_foot();

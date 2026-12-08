<?php
require_once __DIR__ . '/auth.php';
$brand = get_branding();

if (current_user()) {
    header('Location: /index.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    if (!hash_equals(csrf_token(), $token)) {
        $error = 'Session expired. Please reload and try again.';
    } else {
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        $stmt = db()->prepare('SELECT * FROM panel_users WHERE (username = ? OR email = ?) AND active = TRUE LIMIT 1');
        $stmt->execute([$username, $username]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['user'] = [
                'id'       => (int)$user['id'],
                'username' => $user['username'],
                'email'    => $user['email'],
                'role'     => $user['role'],
            ];
            db()->prepare('UPDATE panel_users SET last_login = NOW() WHERE id = ?')->execute([$user['id']]);
            audit_log('login', $user['username'], 'Role: ' . $user['role']);
            header('Location: /index.php');
            exit;
        }
        $error = 'Invalid username or password.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Sign In — <?= htmlspecialchars($brand['app_name']) ?></title>
  <script src="https://cdn.tailwindcss.com"></script>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <style>
    :root { --accent: <?= htmlspecialchars($brand['accent_color']) ?>; }
    body { font-family: 'Inter', system-ui, sans-serif; background-color: #111214; color: #F1F5F9; }
    .btn-accent { background-color: var(--accent); color: #052E16; }
    .btn-accent:hover { filter: brightness(0.92); }
    .input-dark { background: #111214; border: 1px solid #2A2E35; color: #F1F5F9; }
    .input-dark:focus { border-color: var(--accent); outline: none; box-shadow: 0 0 0 2px color-mix(in srgb, var(--accent) 25%, transparent); }
  </style>
</head>
<body class="min-h-screen flex items-center justify-center p-4">
  <div class="w-full max-w-md bg-[#181A1D] rounded-2xl border border-[#26292E] shadow-2xl overflow-hidden">
    <div class="px-8 py-6 border-b border-[#26292E] flex items-center gap-3.5 bg-[#141619]">
      <?= render_brand_logo_html($brand, 'w-11 h-11') ?>
      <div>
        <h1 class="text-white font-bold text-lg tracking-tight leading-tight"><?= htmlspecialchars($brand['app_name']) ?></h1>
        <p class="text-slate-400 text-xs mt-0.5"><?= htmlspecialchars($brand['app_tagline']) ?></p>
      </div>
    </div>

    <form method="POST" class="p-8 space-y-5">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>" />

      <?php if ($error): ?>
        <div class="p-3 rounded-lg bg-rose-500/10 border border-rose-500/30 text-rose-300 text-sm">
          <?= htmlspecialchars($error) ?>
        </div>
      <?php endif; ?>

      <div>
        <label class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">Username or Email</label>
        <input name="username" required autofocus class="input-dark w-full rounded-lg px-3.5 py-2.5 text-sm" placeholder="admin" />
      </div>

      <div>
        <label class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">Password</label>
        <input name="password" type="password" required class="input-dark w-full rounded-lg px-3.5 py-2.5 text-sm" placeholder="••••••••••••" />
      </div>

      <button type="submit" class="btn-accent w-full font-semibold py-2.5 rounded-lg text-sm transition cursor-pointer">
        Sign In to Control Panel
      </button>

      <div class="pt-3 border-t border-[#26292E] flex items-center justify-between text-xs text-slate-400">
        <span>Secured by TLS 1.3</span>
        <a href="https://<?= htmlspecialchars(WEBMAIL_HOST) ?>" target="_blank" style="color: var(--accent)" class="hover:underline font-medium">
          Open Roundcube Webmail ↗
        </a>
      </div>
    </form>
  </div>
</body>
</html>

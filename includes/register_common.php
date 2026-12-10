<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/countries.php';

if (is_logged_in()) { redirect(dashboard_path($_SESSION['role'])); }

$old = ['full_name' => '', 'email' => '', 'phone' => '', 'country' => '', 'birth_date' => ''];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        $errors['form'] = 'Invalid request. Please try again.';
    } else {
        foreach ($old as $k => $v) { $old[$k] = trim($_POST[$k] ?? ''); }
        $password = $_POST['password'] ?? '';
        $confirm  = $_POST['confirm_password'] ?? '';

        // Full name
        $len = mb_strlen($old['full_name']);
        if ($len < 2 || $len > 100) {
            $errors['full_name'] = 'Enter your full name (2 to 100 characters).';
        } elseif (!preg_match("/^[\p{L}][\p{L} .'\-]*$/u", $old['full_name'])) {
            $errors['full_name'] = 'Use letters, spaces, dots, hyphens and apostrophes only.';
        }

        // Email
        if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL) || strlen($old['email']) > 150) {
            $errors['email'] = 'Enter a valid email address.';
        } else {
            $st = $pdo->prepare('SELECT COUNT(*) FROM users WHERE email = ?');
            $st->execute([$old['email']]);
            if ($st->fetchColumn() > 0) { $errors['email'] = 'This email is already registered. Try logging in.'; }
        }

        // Password
        if (strlen($password) < 8 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
            $errors['password'] = 'Use at least 8 characters, with at least one letter and one number.';
        }
        if ($password !== $confirm) { $errors['confirm_password'] = 'The passwords do not match.'; }

        // Phone
        $digits = preg_replace('/\D/', '', $old['phone']);
        if (!preg_match('/^\+?[0-9 \-]{7,20}$/', $old['phone']) || strlen($digits) < 9 || strlen($digits) > 15) {
            $errors['phone'] = 'Enter a valid contact number (9 to 15 digits).';
        }

        // Country
        if (!in_array($old['country'], $COUNTRIES, true)) { $errors['country'] = 'Choose your country.'; }

        // Birth date
        $bd = DateTime::createFromFormat('Y-m-d', $old['birth_date']);
        if (!$bd || $bd->format('Y-m-d') !== $old['birth_date']) {
            $errors['birth_date'] = 'Enter a valid birth date.';
        } elseif ($bd > new DateTime('today')) {
            $errors['birth_date'] = 'Birth date cannot be in the future.';
        } elseif ($bd->diff(new DateTime('today'))->y < 18) {
            $errors['birth_date'] = 'You must be at least 18 years old to register.';
        }

        // Consent
        if (empty($_POST['terms'])) { $errors['terms'] = 'You must agree to continue.'; }
    }

    if (!$errors) {
        try {
            $st = $pdo->prepare('INSERT INTO users (full_name, email, password_hash, phone, country, birth_date, role, account_status)
                                 VALUES (?, ?, ?, ?, ?, ?, ?, \'active\')');
            $st->execute([$old['full_name'], $old['email'], password_hash($password, PASSWORD_DEFAULT),
                          $old['phone'], $old['country'], $old['birth_date'], $reg_role]);
            $new_id = (int)$pdo->lastInsertId();
            add_notification($pdo, $new_id, 'Welcome to TravelWarn LK. Your account has been created.');
            set_flash('success', 'Registration successful. Please log in.');
            $next = safe_next($_GET['next'] ?? '');
            redirect('login.php' . ($next !== '' ? '?next=' . urlencode($next) : ''));
        } catch (PDOException $ex) {
            if ($ex->getCode() === '23000') {
                $errors['email'] = 'This email is already registered. Try logging in.';
            } else {
                error_log($ex->getMessage());
                $errors['form'] = 'Something went wrong. Please try again.';
            }
        }
    }
}

function inv($errors, $k) { return isset($errors[$k]) ? ' is-invalid' : ''; }
function msg($errors, $k) { return isset($errors[$k]) ? '<div class="invalid-feedback">' . e($errors[$k]) . '</div>' : ''; }

$is_owner  = ($reg_role === 'owner');
$page_title = $is_owner ? 'Owner registration' : 'Create account';
$max_birth = date('Y-m-d', strtotime('-18 years'));
require_once __DIR__ . '/header.php';
?>
<div class="login-box" style="max-width:560px;">
  <div class="card shadow-sm">
    <div class="card-body p-4">
      <h1 class="h4 mb-1"><?= $is_owner ? 'Register as an accommodation owner' : 'Create your traveller account' ?></h1>
      <p class="text-muted small mb-3">All fields are required.</p>

      <?php if (isset($errors['form'])): ?>
        <div class="alert alert-danger py-2"><?= e($errors['form']) ?></div>
      <?php elseif ($errors): ?>
        <div class="alert alert-danger py-2">Please fix the highlighted fields.</div>
      <?php endif; ?>

      <form method="post" novalidate>
        <?= csrf_field() ?>
        <div class="mb-3">
          <label class="form-label" for="full_name">Full name</label>
          <input type="text" class="form-control<?= inv($errors,'full_name') ?>" id="full_name" name="full_name"
                 maxlength="100" value="<?= e($old['full_name']) ?>" required>
          <?= msg($errors,'full_name') ?>
        </div>
        <div class="mb-3">
          <label class="form-label" for="email">Email</label>
          <input type="email" class="form-control<?= inv($errors,'email') ?>" id="email" name="email"
                 maxlength="150" value="<?= e($old['email']) ?>" required>
          <?= msg($errors,'email') ?>
        </div>
        <div class="row">
          <div class="col-md-6 mb-3">
            <label class="form-label" for="password">Password</label>
            <input type="password" class="form-control<?= inv($errors,'password') ?>" id="password" name="password" required>
            <?= msg($errors,'password') ?>
          </div>
          <div class="col-md-6 mb-3">
            <label class="form-label" for="confirm_password">Confirm password</label>
            <input type="password" class="form-control<?= inv($errors,'confirm_password') ?>" id="confirm_password" name="confirm_password" required>
            <?= msg($errors,'confirm_password') ?>
          </div>
        </div>
        <div class="mb-3">
          <label class="form-label" for="phone">Contact number</label>
          <input type="tel" class="form-control<?= inv($errors,'phone') ?>" id="phone" name="phone"
                 placeholder="+94 77 123 4567" value="<?= e($old['phone']) ?>" required>
          <?= msg($errors,'phone') ?>
        </div>
        <div class="row">
          <div class="col-md-6 mb-3">
            <label class="form-label" for="country">Country</label>
            <select class="form-select<?= inv($errors,'country') ?>" id="country" name="country" required>
              <option value="">Choose...</option>
              <?php foreach ($COUNTRIES as $c): ?>
                <option value="<?= e($c) ?>" <?= $old['country'] === $c ? 'selected' : '' ?>><?= e($c) ?></option>
              <?php endforeach; ?>
            </select>
            <?= msg($errors,'country') ?>
          </div>
          <div class="col-md-6 mb-3">
            <label class="form-label" for="birth_date">Birth date</label>
            <input type="date" class="form-control<?= inv($errors,'birth_date') ?>" id="birth_date" name="birth_date"
                   min="1900-01-01" max="<?= e($max_birth) ?>" value="<?= e($old['birth_date']) ?>" required>
            <?= msg($errors,'birth_date') ?>
          </div>
        </div>
        <div class="form-check mb-3">
          <input class="form-check-input<?= inv($errors,'terms') ?>" type="checkbox" id="terms" name="terms" value="1">
          <label class="form-check-label small" for="terms">
            I agree that my details are used to run my account, and I understand that
            AI warnings are traveller-reported experiences, not verified facts.
          </label>
          <?= msg($errors,'terms') ?>
        </div>
        <button type="submit" class="btn btn-primary w-100">Register</button>
      </form>
      <hr>
      <p class="small mb-0">Already have an account? <a href="<?= BASE_URL ?>login.php">Login</a></p>
    </div>
  </div>
</div>
<?php require_once __DIR__ . '/footer.php'; ?>
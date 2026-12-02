<?php
require_once __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/../middleware/csrf.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../services/_load.php';

$token = trim((string) ($_GET['token'] ?? ''));
$valid = $token !== '' ? EmailTokenService::findValid($token, EmailTokenService::RESET_PASSWORD) : null;

$error = flash_pull('error');

if ($error === null && $valid === null && $token !== '') {
    $error = 'Tautan reset password tidak valid atau sudah kedaluwarsa. Minta tautan baru.';
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SIPOLI Reset Password</title>
    <link rel="stylesheet" href="./../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.1.0/css/all.css" integrity="sha512-ajhUYg8JAATDFejqbeN7KbF2zyPbbqz04dgOLyGcYEk/MJD3V+HJhJLKvJ2VVlqrr4PwHeGTTWxbI+8teA7snw==" crossorigin="anonymous" referrerpolicy="no-referrer">
</head>

<body>
    <div class="w-full min-h-screen bg-page overflow-hidden flex flex-col md:flex-row">
        <section class="login-sidebar bg-primary-500 md:w-1/2 p-4 flex flex-col">
            <div class="brand-name">
                <a href="./../index.php" class="text-2xl font-bold text-white">Sipoli</a>
            </div>
            <div class="flex flex-col flex-1 items-center justify-center">
                <div class="content">
                    <div class="icon-login w-20 h-20 rounded-full bg-primary-400 mx-auto flex justify-center items-center mb-3">
                        <i class="fas fa-lock text-white text-3xl"></i>
                    </div>
                    <div class="desc">
                        <p class="text-white w-2/3 text-center mx-auto text-lg">Buat password baru untuk akun SIPOLI Anda</p>
                    </div>
                </div>
            </div>
        </section>
        <section class="login-content md:w-1/2 mt-8 px-6 md:px-8">
            <h2 class="text-xl font-bold">Reset Password</h2>
            <p>Password baru minimal 8 karakter.</p>

            <?php if ($error): ?>
                <div class="mt-5 p-3 bg-red-100 text-red-700 rounded-base text-sm">
                    <?= nl2br(e($error)) ?>
                </div>
            <?php endif; ?>

            <?php if ($valid !== null): ?>
                <form action="process-reset-password.php" method="post" class="flex flex-col mt-5">
                    <?= csrf_field() ?>
                    <input type="hidden" name="token" value="<?= e($token) ?>">

                    <div class="mb-5">
                        <label for="password" class="block mb-2.5 text-sm font-medium text-heading">Password Baru</label>
                        <div class="relative">
                            <input type="password" name="password" id="form-password" minlength="8" maxlength="72" autocomplete="new-password" class="bg-neutral-secondary-medium border border-default-medium text-heading text-sm rounded-base focus:ring-primary focus:border-primary block w-full px-3 py-2.5 shadow-xs placeholder:text-body" placeholder="••••••••" required />
                            <div id="eye" class="absolute inset-y-0 inset-e-0 flex items-center text-primary pe-3.5 cursor-pointer transition-colors hover:text-primary-700">
                                <i class="fa fa-eye" aria-hidden="true"></i>
                            </div>
                        </div>
                    </div>

                    <div class="mb-5">
                        <label for="confirm_password" class="block mb-2.5 text-sm font-medium text-heading">Konfirmasi Password Baru</label>
                        <div class="relative">
                            <input type="password" name="confirm_password" id="form-konfirmasi-password" minlength="8" maxlength="72" autocomplete="new-password" class="bg-neutral-secondary-medium border border-default-medium text-heading text-sm rounded-base focus:ring-primary focus:border-primary block w-full px-3 py-2.5 shadow-xs placeholder:text-body" placeholder="••••••••" required />
                            <div id="eye-konfirmasi" class="absolute inset-y-0 inset-e-0 flex items-center text-primary pe-3.5 cursor-pointer transition-colors hover:text-primary-700">
                                <i class="fa fa-eye" aria-hidden="true"></i>
                            </div>
                        </div>
                    </div>

                    <button class="bg-primary hover:bg-primary-600 py-3 rounded-full w-full text-page" type="submit">Simpan Password Baru</button>
                </form>
            <?php endif; ?>

            <div class="mt-3 flex items-center justify-between text-sm">
                <a href="./forgot-password.php" class="text-primary hover:text-primary-700 underline">Minta tautan baru</a>
                <a href="./login.php" class="text-primary hover:text-primary-700 underline">Kembali ke login</a>
            </div>
        </section>
    </div>
    <script src="./../assets/js/app.js"></script>
</body>

</html>

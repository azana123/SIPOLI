<?php
require_once __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/../middleware/csrf.php';

$error   = flash_pull('error');
$success = flash_pull('success');
$old     = $_SESSION['old'] ?? [];
unset($_SESSION['old']);
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SIPOLI Lupa Password</title>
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
                        <i class="fas fa-key text-white text-3xl"></i>
                    </div>
                    <div class="desc">
                        <p class="text-white w-2/3 text-center mx-auto text-lg">Atur ulang password akun SIPOLI Anda lewat email</p>
                    </div>
                </div>
            </div>
        </section>
        <section class="login-content md:w-1/2 mt-8 px-6 md:px-8">
            <h2 class="text-xl font-bold">Lupa Password</h2>
            <p>Masukkan email yang terdaftar. Kami akan mengirim tautan untuk membuat password baru.</p>

            <form action="process-forgot-password.php" method="post" class="flex flex-col mt-5">
                <?= csrf_field() ?>

                <?php if ($success): ?>
                    <div class="mb-4 p-3 bg-green-100 text-green-700 rounded-base text-sm">
                        <?= e($success) ?>
                    </div>
                <?php endif; ?>

                <?php if ($error): ?>
                    <div class="mb-4 p-3 bg-red-100 text-red-700 rounded-base text-sm">
                        <?= nl2br(e($error)) ?>
                    </div>
                <?php endif; ?>

                <div class="mb-5">
                    <label for="email" class="block mb-2.5 text-sm font-medium text-heading">Email</label>
                    <input type="email" name="email" id="email" maxlength="254" autocomplete="email" value="<?= e($old['email'] ?? '') ?>" class="bg-neutral-secondary-medium border border-default-medium text-heading text-sm rounded-base focus:ring-primary focus:border-primary block w-full px-3 py-2.5 shadow-xs placeholder:text-body" placeholder="nama@student.polinema.ac.id" required />
                </div>

                <button class="bg-primary hover:bg-primary-600 py-3 rounded-full w-full text-page" type="submit">Kirim Tautan Reset</button>
            </form>

            <div class="mt-3 flex items-center justify-between text-sm">
                <a href="./login.php" class="text-primary hover:text-primary-700 underline">Kembali ke login</a>
                <a href="./register.php" class="text-primary hover:text-primary-700 underline">Daftar akun</a>
            </div>
        </section>
    </div>
</body>

</html>

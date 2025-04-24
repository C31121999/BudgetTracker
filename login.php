<?php include 'config.php'; ?>
<html>
<head>
  <link rel="stylesheet" href="assets/css/style.css">
  <script src="assets/js/script.js" defer></script>
</head>
<body>
  <form action="auth/login.php" method="POST">
    <h2>Login</h2>
    <input type="email" name="email" placeholder="Email" required>
    <input type="password" name="password" placeholder="Password" required>
    <button type="submit">Login</button>
    <a href="forgot_password.php">Forgot Password?</a>
    <a href="register.php">Register</a>
  </form>
</body>
</html>
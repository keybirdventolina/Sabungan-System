<?php
session_start();
session_unset();
session_destroy();
header('Location: /sabungan/teller/login.php');
exit();
?>

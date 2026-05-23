<?php
require_once 'includes/auth.php';
startAppSession();
clearCurrentUser();
setFlashMessage('success', 'Logged out successfully.');
session_destroy();
header('Location: index.php');
exit;

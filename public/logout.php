<?php
session_start();
session_destroy();
header("Location: dn_login.html");
exit;
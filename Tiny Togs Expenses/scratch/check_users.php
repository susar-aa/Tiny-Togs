<?php
$p = new PDO('mysql:host=localhost', 'root', '');
print_r($p->query("SELECT User, Host FROM mysql.user")->fetchAll(PDO::FETCH_ASSOC));

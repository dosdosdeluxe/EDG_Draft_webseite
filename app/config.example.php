<?php
// Vorlage. Die echte config.php liegt NUR auf dem Server, außerhalb aller Webordner,
// und gehört nie ins Repository.
return [
    // Nur mit genau 'prototype' läuft die App.
    'environment' => 'prototype',
    // Adresse der index.php. Links in Mails kommen nur von hier.
    'base_url' => 'https://DOMAIN/dev26/mitglieder/index.php',
    // Mindestens 32 zufällige Zeichen, z. B. aus:  openssl rand -base64 48
    'secret' => 'BITTE-AENDERN',
    'db_path' => __DIR__ . '/.ht-edg.sqlite',
    'mail' => [
        // off | mailbox (Testpostfach in der App) | real. Alles andere zählt als off.
        'mode' => 'mailbox',
        'from' => 'prototyp@example.org',
        // Im Modus real geht Post ausschließlich an diese eine Adresse.
        'real_only_to' => '',
    ],
    // Zusätzliches Admin-Konto, angelegt beim ersten Start.
    'bootstrap_admin_email' => '',
    // Kosten für bcrypt. Weglassen: PHP-Standard. Niedriger nur in Tests.
    // 'password_cost' => 12,
];

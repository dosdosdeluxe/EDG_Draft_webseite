<?php namespace Edg; defined('EDG_APP') || exit;
[$class, $sign] = ['aktiv' => ['badge--done', '&#10003;'], 'ruhend' => ['badge--open', '&#9679;'], 'ausgetreten' => ['badge--running', '&#10007;']][$status];
?><span class="badge <?= $class ?>"><span aria-hidden="true"><?= $sign ?></span> <?= e(MemberRepo::STATUS[$status]) ?></span>

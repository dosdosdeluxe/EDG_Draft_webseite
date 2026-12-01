<?php namespace Edg; defined('EDG_APP') || exit;
// $member (row with first_name, last_name), $avatar (Avatars::of or null)
if ($avatar && $avatar['motif'] !== null): ?><?= Avatars::svg($avatar['motif']) ?>
<?php elseif ($avatar): ?><img class="app-avatar" src="?r=avatar&amp;v=<?= (int) $avatar['updated_at'] ?>" alt="" width="96" height="96">
<?php else: ?><span class="app-avatar app-avatar--initialen" aria-hidden="true"><?= e(Avatars::initials($member)) ?></span><?php endif;

<?php

/**
 * The link of My account to the administration of an owner says "Manage my
 * properties" ("Gérer mes établissements"): an owner may run a resort, a
 * guest house or a campsite, not only a hotel. Only the texts still as
 * installed by 0051 (or translated so on the demo) are changed; a text the
 * site has written itself is left untouched.
 */
return static function (\PDO $db): void {
    $renamed = [
        'Gérer mes hôtels' => 'Gérer mes établissements',
        'Manage my hotels' => 'Manage my properties',
        'إدارة فنادقي' => 'إدارة منشآتي'
    ];
    $update = $db->prepare('UPDATE pm_text SET value = :new WHERE name = :name AND value = :old');
    foreach ($renamed as $old => $new) {
        $update->execute([':new' => $new, ':name' => 'MR_MANAGE_HOTELS', ':old' => $old]);
    }
};

<?php

$ids = function ($value): array {
    $result = [];
    foreach (explode(',', (string) $value) as $item) {
        $id = filter_var(trim($item), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id !== false) $result[] = $id;
    }
    return array_values(array_unique($result));
};

return [
    'restricted_ids' => $ids(env('RESTRICTED_QUEST_IDS', '')),
    'allowed_user_ids' => $ids(env('RESTRICTED_QUEST_USER_IDS', '61,124')),
];

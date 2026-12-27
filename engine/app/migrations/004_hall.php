<?php
use Town\Core\{Db, Schema};

return [
    'tables' => function (Schema $s) {
        $s->column('sessions', 'hall', 'int=0');              // until when the town hall is open for this device
        $s->column('members', 'closed_until', 'int=0');       // 0 is for good
        $s->column('members', 'closed_why', 'str:200=');
        $s->column('members', 'closed_from', 'str:10=');      // what the account was before
        $s->column('topics', 'batch', 'int=0');               // removed together with everything else of one person
        $s->column('posts', 'batch', 'int=0');
        $s->index('posts', 'made');
        $s->index('posts', 'batch');
        $s->index('topics', 'batch');
        $s->index('staff_log', 'member');
        $s->index('staff_log', 'target');
    },
    'rows' => function (Db $db) {
        $admins = (int) $db->val("SELECT id FROM {groups} WHERE slot = 'admins'");
        foreach ($admins ? ['admin.members', 'admin.groups', 'admin.boards', 'admin.settings', 'admin.log'] : [] as $r) $db->put('group_rights', ['grp' => $admins, 'name' => $r, 'scope' => 'all', 'target' => 0], ['value' => 1]);
    },
];

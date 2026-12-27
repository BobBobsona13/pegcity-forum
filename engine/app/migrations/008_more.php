<?php
use Town\Core\{Db, Schema};

return [
    'tables' => function (Schema $s) {
        $s->column('members', 'sign', 'str:300=');            // what stands under their posts
        $s->column('members', 'show_signs', 'bool=1');
        // mails about what the bell tells. mail_sure: when a link in a mail to this address was opened. mailed_at: up to here everything went out
        $s->column('members', 'mails', 'key:8=none');
        $s->column('members', 'mails_for', 'key:8=all');
        $s->column('members', 'mail_sure', 'int=0');
        $s->column('members', 'mailed_at', 'int=0');
        // the number of a topic that went into another one, and where it is now
        $s->table('detours', ['id' => 'id', 'old' => 'int', 'topic' => 'int', 'made' => 'int'], ['old'], ['topic']);
        $s->index('members', 'mails,mailed_at');
        $s->index('alerts', 'topic');
        $s->index('topic_reads', 'topic');
    },
    'rows' => function (Db $db) {
        foreach ($db->column("SELECT id FROM {groups} WHERE slot IN ('members', 'moderators', 'admins')") as $id) $db->put('group_rights', ['grp' => $id, 'name' => 'sign.use', 'scope' => 'all', 'target' => 0], ['value' => 1]);
        $db->put('settings', ['name' => 'alert_mails'], ['value' => '1']);
        $db->put('settings', ['name' => 'alert_mails_hour'], ['value' => '200']);
    },
];

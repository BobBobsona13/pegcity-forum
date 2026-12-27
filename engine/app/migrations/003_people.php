<?php
use Town\Core\{Db, Schema};

return [
    'tables' => function (Schema $s) {
        $s->column('members', 'photo', 'key:40=');
        $s->column('members', 'motto', 'str:120=');
        $s->column('members', 'place', 'str:60=');
        $s->column('members', 'site', 'str:200=');
        $s->column('members', 'about', 'text?');
        $s->column('members', 'show_seen', 'bool=1');
        $s->column('members', 'auto_follow', 'bool=1');
        $s->column('members', 'letters_from', 'str:8=all');
        // live = 0 remembers that somebody stopped following, so writing there again does not start it anew
        $s->table('follows', ['id' => 'id', 'member' => 'int', 'kind' => 'key:8', 'target' => 'int', 'live' => 'bool=1', 'made' => 'int'], ['member,kind,target'], ['kind,target,live']);
        $s->table('blocks', ['id' => 'id', 'member' => 'int', 'other' => 'int', 'made' => 'int'], ['member,other'], ['other']);
        // numbers only: what they point at is looked up, and checked, when somebody reads them
        $s->table('alerts', ['id' => 'id', 'member' => 'int', 'slot' => 'key:40', 'kind' => 'key:8', 'who' => 'int', 'n' => 'int=1', 'topic' => 'int=0', 'post' => 'int=0', 'since' => 'int', 'made' => 'int', 'seen_at' => 'int=0'], ['member,slot'], ['member,made', 'who']);
        $s->table('talks', ['id' => 'id', 'title' => 'str:120', 'member' => 'int', 'made' => 'int', 'letters' => 'int=0', 'last_letter' => 'int=0', 'last_at' => 'int=0', 'last_member' => 'int=0', 'last_name' => 'str:40='], [], ['last_at']);
        $s->table('talk_people', ['id' => 'id', 'talk' => 'int', 'member' => 'int', 'name' => 'str:40', 'seen' => 'int=0', 'left_at' => 'int=0'], ['talk,member'], ['member,left_at']);
        $s->table('letters', ['id' => 'id', 'talk' => 'int', 'member' => 'int', 'name' => 'str:40', 'body' => 'long', 'made' => 'int', 'once' => 'key:64?'], ['once'], ['talk,id', 'member']);
        $s->table('finds', ['id' => 'id', 'post' => 'int', 'title' => 'words', 'body' => 'words'], ['post'], [], ['title', 'title,body']);
        $s->column('reports', 'letter', 'int=0');
        $s->column('reports', 'copy', 'long?');
    },
    'rows' => function (Db $db) {
        $ids = array_column($db->all("SELECT id, slot FROM {groups} WHERE slot <> ''"), 'id', 'slot');
        $yes = function (array $rights, array $slots) use ($db, $ids) {
            foreach ($rights as $r) foreach ($slots as $s) if (isset($ids[$s])) $db->put('group_rights', ['grp' => $ids[$s], 'name' => $r, 'scope' => 'all', 'target' => 0], ['value' => 1]);
        };
        $yes(['photo.use', 'letter.send'], ['members', 'moderators', 'admins']);
        $yes(['search.use'], ['guests', 'members', 'moderators', 'admins']);
        $yes(['member.tools'], ['moderators', 'admins']);
        // posts from before this version are added to the search a few at a time, after pages are out
        $db->put('settings', ['name' => 'finds_at'], ['value' => '0']);
        $db->put('settings', ['name' => 'finds_to'], ['value' => (string) (int) $db->val('SELECT MAX(id) FROM {posts}')]);
    },
];

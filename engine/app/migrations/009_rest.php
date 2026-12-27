<?php
use Town\Core\{Db, Schema};

return [
    'tables' => function (Schema $s) {
        // what the team looks at before it goes up. target: the topic, thing, version or album. board: only for a new topic. wish: who sees the album then
        $s->table('waits', [
            'id' => 'id', 'kind' => 'key:8', 'target' => 'int=0', 'board' => 'int=0', 'wish' => 'key:8=', 'member' => 'int', 'name' => 'str:40', 'title' => 'str:200=', 'body' => 'long?',
            'made' => 'int', 'refused_at' => 'int=0', 'refused_by' => 'int=0', 'why' => 'str:300=', 'once' => 'key:64?',
        ], ['once'], ['refused_at,id', 'member,id', 'kind,target']);
        foreach (['things', 'issues', 'albums', 'pictures', 'clips', 'alerts'] as $t) $s->column($t, 'wait', 'int=0');
        // who sees an album: all, some (album_people) or me
        $s->column('albums', 'who', 'key:8=all');
        $s->table('album_people', ['id' => 'id', 'album' => 'int', 'member' => 'int'], ['album,member'], ['member']);
        $s->column('clips', 'letter', 'int=0');
        $s->index('clips', 'letter');
        $s->index('clips', 'wait');
        // the animated GIF lies beside the still pictures
        foreach (['clips', 'pictures'] as $t) $s->column($t, 'moves', 'bool=0');
    },
    'rows' => function (Db $db) {
        // everybody goes on as before: a check only starts when the team asks for it
        foreach ($db->column("SELECT id FROM {groups} WHERE slot <> 'guests'") as $id) foreach (['post.free', 'things.free', 'gallery.free'] as $r) $db->put('group_rights', ['grp' => $id, 'name' => $r, 'scope' => 'all', 'target' => 0], ['value' => 1]);
        foreach ($db->column("SELECT grp FROM {group_rights} WHERE name = 'letter.send' AND scope = 'all' AND value = 1") as $id) $db->put('group_rights', ['grp' => $id, 'name' => 'letter.files', 'scope' => 'all', 'target' => 0], ['value' => 1]);
        $db->put('settings', ['name' => 'check_first'], ['value' => '0']);
    },
];

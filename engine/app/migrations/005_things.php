<?php
use Town\Core\{Db, Schema};

return [
    'tables' => function (Schema $s) {
        $s->table('shelves', ['id' => 'id', 'name' => 'str:60', 'about' => 'str:200=', 'object' => 'str:20=', 'sort' => 'int=0', 'n' => 'int=0'], [], ['sort']);
        $s->table('things', [
            'id' => 'id', 'shelf' => 'int', 'title' => 'str:120', 'line' => 'str:160=', 'body' => 'long', 'terms' => 'str:10=free', 'member' => 'int', 'name' => 'str:40', 'made' => 'int', 'changed_at' => 'int=0',
            'version' => 'int=0', 'cover' => 'key:40=', 'got' => 'int=0', 'rated' => 'int=0', 'stars' => 'int=0', 'score' => 'int=0', 'picked' => 'int=0',
            'hidden' => 'bool=0', 'hidden_by' => 'int=0', 'hidden_at' => 'int=0', 'hidden_why' => 'str:200=', 'batch' => 'int=0', 'once' => 'key:64?',
        ], ['once'], ['shelf,hidden,changed_at', 'hidden,changed_at', 'hidden,score', 'hidden,got', 'hidden,picked', 'member,hidden', 'batch']);
        // a version is a file in our store, or a link. Never both
        $s->table('issues', ['id' => 'id', 'thing' => 'int', 'number' => 'str:20', 'notes' => 'text?', 'file' => 'key:40=', 'file_name' => 'str:160=', 'size' => 'int=0', 'type' => 'str:12=', 'hash' => 'key:64=', 'inside' => 'long?', 'link' => 'str:500=', 'got' => 'int=0', 'made' => 'int'], [], ['thing']);
        // thing = 0: put into a form that was not sent yet
        $s->table('shots', ['id' => 'id', 'thing' => 'int=0', 'member' => 'int', 'name' => 'key:40', 'w' => 'int', 'h' => 'int', 'sort' => 'int=0', 'made' => 'int'], ['name'], ['thing,sort', 'member,thing']);
        $s->table('ratings', [
            'id' => 'id', 'thing' => 'int', 'member' => 'int', 'name' => 'str:40', 'stars' => 'int', 'body' => 'text?', 'number' => 'str:20=', 'made' => 'int', 'changed_at' => 'int=0', 'answer' => 'text?', 'answer_at' => 'int=0',
            'hidden' => 'bool=0', 'hidden_by' => 'int=0', 'hidden_at' => 'int=0', 'hidden_why' => 'str:200=', 'batch' => 'int=0',
        ], ['thing,member'], ['member', 'batch']);
        // who fetched what, so everybody counts once and can be told about a newer version
        $s->table('gets', ['id' => 'id', 'thing' => 'int', 'issue' => 'int', 'member' => 'int=0', 'who' => 'key:64', 'at' => 'int'], ['issue,who'], ['member,thing', 'thing', 'at']);
        $s->table('uploads', ['id' => 'id', 'token' => 'key:40', 'member' => 'int', 'file' => 'key:40', 'name' => 'str:160', 'size' => 'int', 'came' => 'int=0', 'done' => 'bool=0', 'hash' => 'key:64=', 'inside' => 'long?', 'made' => 'int'], ['token'], ['member', 'made']);
        $s->table('thing_finds', ['id' => 'id', 'thing' => 'int', 'title' => 'words', 'body' => 'words'], ['thing'], [], ['title', 'title,body']);
        $s->column('alerts', 'thing', 'int=0');
        $s->index('alerts', 'thing');
        $s->column('reports', 'thing', 'int=0');
        $s->column('reports', 'rating', 'int=0');
    },
    'rows' => function (Db $db) {
        $ids = array_column($db->all("SELECT id, slot FROM {groups} WHERE slot <> ''"), 'id', 'slot');
        $yes = function (array $rights, array $slots) use ($db, $ids) {
            foreach ($rights as $r) foreach ($slots as $s) if (isset($ids[$s])) $db->put('group_rights', ['grp' => $ids[$s], 'name' => $r, 'scope' => 'all', 'target' => 0], ['value' => 1]);
        };
        $yes(['things.see', 'things.get'], ['guests', 'members', 'moderators', 'admins']);
        $yes(['things.share', 'things.rate', 'things.report'], ['members', 'moderators', 'admins']);
        $yes(['things.tools'], ['moderators', 'admins']);
        $yes(['admin.things'], ['admins']);
        foreach ([
            ['Maps and levels', 'Places to walk through, finished or half built.', 'globe'], ['Models', 'Things with corners, for games and for printing.', 'train'], ['Pixel art and icons', 'Sprites, tiles and small signs.', 'heart'],
            ['Sound', 'Loops, effects and whole songs.', 'cassette'], ['Scripts and shaders', 'Code to drop into your own game.', 'floppy'], ['Fonts', 'Letters you may use.', 'letter'], ['Guides', 'How it is done, written down.', 'notebook'],
        ] as $i => [$name, $about, $object]) $db->insert('shelves', ['name' => $name, 'about' => $about, 'object' => $object, 'sort' => $i + 1]);
        $db->put('settings', ['name' => 'files_most'], ['value' => '100']);       // megabytes, one file
        $db->put('settings', ['name' => 'files_each'], ['value' => '1000']);      // megabytes, everything of one member. 0 is no limit
        $db->put('settings', ['name' => 'files_kinds'], ['value' => Town\Town\Files::USUAL]);
    },
];

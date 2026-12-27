<?php
use Town\Core\{Db, Schema};

return [
    'tables' => function (Schema $s) {
        // news: what a topic does not know about itself. topic = nothing: it waits for its time, or is a draft, and its title and text are here
        $s->table('stories', ['id' => 'id', 'topic' => 'int?', 'member' => 'int', 'name' => 'str:40', 'title' => 'str:120=', 'body' => 'long?', 'line' => 'str:300=', 'cover' => 'int=0', 'lamp' => 'bool=0', 'picked' => 'bool=0', 'at' => 'int=0', 'up_at' => 'int=0', 'why' => 'str:200=', 'made' => 'int', 'changed_at' => 'int=0', 'once' => 'key:64?'],
            ['topic', 'once'], ['picked,at', 'up_at', 'lamp', 'member']);
        // the front page, as it was arranged each time. The setting "home" says which one is up
        $s->table('homes', ['id' => 'id', 'member' => 'int', 'name' => 'str:40=', 'made' => 'int', 'trial' => 'bool=0', 'plan' => 'long'], [], ['trial,member']);
        $s->index('topics', 'board,hidden,made');
        $s->index('picture_likes', 'at');
    },
    'rows' => function (Db $db) {
        $ids = array_column($db->all("SELECT id, slot FROM {groups} WHERE slot <> ''"), 'id', 'slot');
        foreach (['news.write' => ['moderators', 'admins'], 'admin.home' => ['admins']] as $r => $slots) {
            foreach ($slots as $s) if (isset($ids[$s])) $db->put('group_rights', ['grp' => $ids[$s], 'name' => $r, 'scope' => 'all', 'target' => 0], ['value' => 1]);
        }
        $db->put('settings', ['name' => 'home'], ['value' => '0']);         // 0: as the town was built
    },
];

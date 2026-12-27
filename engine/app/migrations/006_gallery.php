<?php
use Town\Core\{Db, Schema};

return [
    'tables' => function (Schema $s) {
        $gone = ['hidden' => 'bool=0', 'hidden_by' => 'int=0', 'hidden_at' => 'int=0', 'hidden_why' => 'str:200=', 'batch' => 'int=0'];
        // n and likes count the pictures that are up. cover is one of them
        $s->table('albums', ['id' => 'id', 'title' => 'str:120', 'about' => 'text?', 'member' => 'int', 'name' => 'str:40', 'made' => 'int', 'changed_at' => 'int=0', 'cover' => 'int=0', 'n' => 'int=0', 'likes' => 'int=0', 'told' => 'bool=0'] + $gone + ['once' => 'key:64?'],
            ['once'], ['hidden,n,changed_at', 'hidden,likes', 'member,hidden', 'batch']);
        // a picture is one in our store, or a link. Never both. album = 0: put into a form that was not sent yet
        $s->table('pictures', ['id' => 'id', 'album' => 'int=0', 'member' => 'int', 'name' => 'str:40', 'title' => 'str:120=', 'about' => 'text?', 'file' => 'key:40=', 'link' => 'str:500=', 'w' => 'int=0', 'h' => 'int=0', 'size' => 'int=0', 'sort' => 'int=0', 'likes' => 'int=0', 'remarks' => 'int=0', 'made' => 'int', 'changed_at' => 'int=0'] + $gone,
            [], ['album,hidden,sort', 'member,album', 'hidden,album,made', 'file', 'batch']);
        $s->table('picture_likes', ['picture' => 'int', 'member' => 'int', 'at' => 'int'], ['picture,member'], ['member']);
        $s->table('remarks', ['id' => 'id', 'picture' => 'int', 'member' => 'int', 'name' => 'str:40', 'body' => 'text', 'made' => 'int', 'changed_at' => 'int=0'] + $gone + ['once' => 'key:64?'], ['once'], ['picture,hidden,id', 'member,hidden', 'batch']);
        $s->table('album_finds', ['id' => 'id', 'album' => 'int', 'title' => 'words', 'body' => 'words'], ['album'], [], ['title', 'title,body']);
        // what hangs on a post: a picture that was drawn anew, or a file in the store. post = 0: the form is still open
        $s->table('clips', ['id' => 'id', 'post' => 'int=0', 'member' => 'int', 'pic' => 'bool=0', 'file' => 'key:40', 'file_name' => 'str:160=', 'type' => 'str:12=', 'size' => 'int=0', 'hash' => 'key:64=', 'w' => 'int=0', 'h' => 'int=0', 'sort' => 'int=0', 'got' => 'int=0', 'made' => 'int'], [], ['post,sort', 'member,post']);
        foreach (['alerts', 'reports'] as $t) foreach (['album', 'picture', 'remark'] as $c) $s->column($t, $c, 'int=0');
        foreach (['alerts', 'reports'] as $t) $s->index($t, 'album');
    },
    'rows' => function (Db $db) {
        $ids = array_column($db->all("SELECT id, slot FROM {groups} WHERE slot <> ''"), 'id', 'slot');
        $yes = function (array $rights, array $slots) use ($db, $ids) {
            foreach ($rights as $r) foreach ($slots as $s) if (isset($ids[$s])) $db->put('group_rights', ['grp' => $ids[$s], 'name' => $r, 'scope' => 'all', 'target' => 0], ['value' => 1]);
        };
        $yes(['gallery.see'], ['guests', 'members', 'moderators', 'admins']);
        $yes(['gallery.hang', 'gallery.talk', 'gallery.report', 'post.files'], ['members', 'moderators', 'admins']);
        $yes(['gallery.tools'], ['moderators', 'admins']);
        $yes(['admin.gallery'], ['admins']);
        $db->put('settings', ['name' => 'gallery_each'], ['value' => '200']);     // pictures in one album
        $db->put('settings', ['name' => 'gallery_most'], ['value' => '15']);      // megabytes, one picture before it is made smaller
        $db->put('settings', ['name' => 'gallery_links'], ['value' => '1']);      // may people hang pictures from other sites?
    },
];

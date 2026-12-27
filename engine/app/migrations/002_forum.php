<?php
use Town\Core\{Db, Schema};

return [
    'tables' => function (Schema $s) {
        $s->table('topics', [
            'id' => 'id', 'board' => 'int', 'title' => 'str:120', 'member' => 'int', 'name' => 'str:40', 'made' => 'int',
            'first_post' => 'int=0', 'last_post' => 'int=0', 'last_at' => 'int=0', 'last_member' => 'int=0', 'last_name' => 'str:40=',
            'posts' => 'int=0', 'views' => 'int=0', 'folk' => 'str:160=', 'pinned' => 'bool=0', 'locked' => 'bool=0', 'hidden' => 'bool=0', 'hidden_by' => 'int=0', 'hidden_why' => 'str:200=',
        ], [], ['board,hidden,pinned,last_at', 'hidden,last_at', 'member']);
        $s->table('posts', [
            'id' => 'id', 'topic' => 'int', 'member' => 'int', 'name' => 'str:40', 'body' => 'long', 'made' => 'int', 'edited_at' => 'int=0', 'edited_by' => 'str:40=',
            'likes' => 'int=0', 'hidden' => 'bool=0', 'hidden_by' => 'int=0', 'hidden_at' => 'int=0', 'hidden_why' => 'str:200=', 'once' => 'key:64?',
        ], ['once'], ['topic,hidden,id', 'member,hidden']);
        $s->table('likes', ['post' => 'int', 'member' => 'int', 'at' => 'int'], ['post,member'], ['member']);
        $s->table('topic_reads', ['member' => 'int', 'topic' => 'int', 'post' => 'int', 'at' => 'int'], ['member,topic'], ['at']);
        $s->table('board_reads', ['member' => 'int', 'board' => 'int', 'post' => 'int', 'at' => 'int'], ['member,board']);
        $s->table('reports', ['id' => 'id', 'post' => 'int', 'member' => 'int', 'why' => 'str:300', 'made' => 'int', 'closed_at' => 'int=0', 'closed_by' => 'int=0'], [], ['closed_at', 'post']);
        $s->column('boards', 'last_topic', 'int=0');
        $s->column('members', 'from_post', 'int=0');          // what was there before somebody moved in is not new to them
        $s->column('presence', 'topic', 'int=0');
    },
    'rows' => function (Db $db) {
        $ids = array_column($db->all("SELECT id, slot FROM {groups} WHERE slot <> ''"), 'id', 'slot');
        $yes = function (array $rights, array $slots) use ($db, $ids) {
            foreach ($rights as $r) foreach ($slots as $s) if (isset($ids[$s])) $db->put('group_rights', ['grp' => $ids[$s], 'name' => $r, 'scope' => 'all', 'target' => 0], ['value' => 1]);
        };
        $yes(['topic.start', 'post.reply', 'post.edit', 'post.like', 'post.report'], ['members', 'moderators', 'admins']);
        $yes(['post.tools', 'topic.tools'], ['moderators', 'admins']);
        // News is written by the team and answered by everybody
        $news = (int) $db->val("SELECT id FROM {boards} WHERE landmark = 'lamp' ORDER BY id LIMIT 1");
        if ($news && isset($ids['members'])) $db->put('group_rights', ['grp' => $ids['members'], 'name' => 'topic.start', 'scope' => 'board', 'target' => $news], ['value' => 0]);
        $db->put('settings', ['name' => 'news_board'], ['value' => (string) $news]);
    },
];

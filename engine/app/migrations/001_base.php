<?php
use Town\Core\{Db, Schema};

return [
    'tables' => function (Schema $s) {
        $s->table('settings', ['name' => 'key:60', 'value' => 'text'], ['name']);
        $s->table('members', [
            'id' => 'id', 'name' => 'str:40', 'name_key' => 'key:80', 'mail' => 'str:190', 'mail_key' => 'key:190', 'password' => 'str:255',
            'state' => 'str:10=active', 'founder' => 'bool=0', 'house' => 'int=0', 'floors' => 'int=2', 'figure' => 'str:20=wren', 'light' => 'str:5=day',
            'joined' => 'int', 'seen' => 'int=0', 'posts' => 'int=0',
        ], ['name_key', 'mail_key'], ['seen', 'joined']);
        $s->table('groups', ['id' => 'id', 'name' => 'str:40', 'slot' => 'str:12=', 'title' => 'str:40=', 'colour' => 'str:7=', 'staff' => 'bool=0', 'sort' => 'int=0'], [], ['slot']);
        $s->table('member_groups', ['member' => 'int', 'grp' => 'int', 'main' => 'bool=0'], ['member,grp'], ['grp']);
        $s->table('group_rights', ['grp' => 'int', 'name' => 'key:40', 'scope' => 'key:8=all', 'target' => 'int=0', 'value' => 'int'], ['grp,name,scope,target']);
        $s->table('sections', ['id' => 'id', 'name' => 'str:60', 'sort' => 'int=0']);
        $s->table('boards', ['id' => 'id', 'section' => 'int', 'name' => 'str:60', 'about' => 'str:200=', 'landmark' => 'str:20=', 'label' => 'str:20=', 'sort' => 'int=0', 'topics' => 'int=0', 'posts' => 'int=0'], [], ['section']);
        $s->table('sessions', ['id' => 'id', 'token' => 'key:64', 'member' => 'int', 'made' => 'int', 'seen' => 'int', 'until' => 'int', 'ip' => 'str:45=', 'agent' => 'str:190='], ['token'], ['member', 'until']);
        $s->table('tickets', ['id' => 'id', 'kind' => 'str:12', 'token' => 'key:64', 'member' => 'int', 'data' => 'text', 'until' => 'int'], ['token'], ['member', 'until']);
        $s->table('limits', ['name' => 'key:64', 'hits' => 'int', 'until' => 'int'], ['name'], ['until']);
        $s->table('presence', ['who' => 'key:64', 'member' => 'int=0', 'board' => 'int=0', 'seen' => 'int'], ['who'], ['seen']);
        $s->table('staff_log', ['id' => 'id', 'member' => 'int', 'action' => 'str:40', 'target' => 'str:80=', 'details' => 'text', 'at' => 'int'], [], ['at']);
    },
    'rows' => function (Db $db) {
        $ids = [];
        foreach ([['Guests', 'guests', '', '', 0], ['Members', 'members', '', '', 0], ['Moderators', 'moderators', 'Moderator', '#f7c244', 1], ['Admins', 'admins', 'Admin', '#c9382a', 1]] as $i => [$n, $slot, $title, $colour, $staff]) {
            $ids[$slot] = $db->insert('groups', ['name' => $n, 'slot' => $slot, 'title' => $title, 'colour' => $colour, 'staff' => $staff, 'sort' => $i]);
        }
        // what was there in this version. Later rights come with their own migration, so a new town and an old one end up the same
        $all = ['guests', 'members', 'moderators', 'admins'];
        foreach (['town.enter' => $all, 'members.see' => $all, 'board.see' => $all, 'board.read' => $all, 'admin.enter' => ['admins']] as $right => $slots) {
            foreach ($slots as $slot) $db->insert('group_rights', ['grp' => $ids[$slot], 'name' => $right, 'scope' => 'all', 'target' => 0, 'value' => 1]);
        }
        $n = 0;
        foreach ([
            'Town square' => [
                ['lamp', 'News', 'News', 'Announcements, and what changed on the site.'],
                ['mailbox', 'Say hello', 'Say hello', 'New here? Tell us what you make.'],
                ['mug', 'Off topic', 'Off topic', 'Anything that has nothing to do with games.'],
                ['lifebuoy', 'Help', 'Help', 'How things work here, and what is broken.']],
            'Workshops' => [
                ['foldmap', 'Mods and maps', 'Mods and maps', 'Levels, mods and the tools that build them.'],
                ['jar', 'Art and models', 'Art', 'Pixels, polygons and paint, finished or not.'],
                ['boombox', 'Sound and music', 'Music', 'Loops, effects and full soundtracks.'],
                ['computer', 'Code and tools', 'Code and tools', 'Scripts, shaders, engines and small utilities.']],
            'Playhouse' => [
                ['arcade', 'Now playing', 'Now playing', 'What is on your screen this week.'],
                ['meeple', 'Find a team', 'Find a team', 'Co-op nights, jams and people to build with.'],
                ['cartridge', 'Old games', 'Old games', 'Cartridges, floppies and fond memories.'],
                ['trophy', 'Contests', 'Contests', 'Monthly briefs, entries and winners.']],
        ] as $section => $boards) {
            $s = $db->insert('sections', ['name' => $section, 'sort' => $n++]);
            foreach ($boards as $i => [$mark, $name, $label, $about]) $db->insert('boards', ['section' => $s, 'name' => $name, 'about' => $about, 'landmark' => $mark, 'label' => $label, 'sort' => $i]);
        }
    },
];

<?php
use Town\Core\{Db, Schema};

// The first texts of the forum in shorter words. Whatever the owner wrote stays as it is.
return [
    'tables' => function (Schema $s) {},
    'rows' => function (Db $db) {
        foreach ([
            'headline' => ['A harbour town for people who make things for games', 'A forum for people who make games'],
            'rules' => ["Be kind. You can take a mod apart without taking its maker apart.\n\nShare what you may share. Say who made it when it was not you.\n\nNo adverts, no spam, and nothing that is against the law.\n\nIf something is wrong, tell the team instead of arguing. They decide, and they will explain why.",
                "Be kind and respectful.\n\nOnly share what you have the right to share, and give credit.\n\nNo spam, no ads, nothing illegal.\n\nReport problems instead of arguing."],
            'privacy' => ["We keep the name, mail address and password you gave when you moved in. The password is scrambled, so nobody can read it. Your mail address is only seen by the people who run the town. We only write to it about your account, and about your alerts if you ask for that.\n\nWhile you are signed in we keep the address of your connection and the name of your browser, so you can see your own devices and sign them out. Those who look after the accounts can see this too, to keep trouble out.\n\nYour profile, your picture and your posts can be read by everybody who may enter. Letters can only be read by the people they are for. That goes for the pictures and files on them too. If one of them reports a letter, the team gets a copy of that letter and sees what is on it.\n\nWhen you download something while you are signed in, we remember that, so you can rate it and see when there is a newer version. Others only see how often it was downloaded.\n\nWe use small cookies to keep you signed in, to protect forms and to remember day or night. There are no adverts and nobody follows you around.",
                "We store your username, email and password. Passwords are hashed. Only admins can see your email. We use it for your account, and for alerts if you turn them on.\n\nWhile you are signed in we store your IP address and browser, so you can see and sign out your devices. Admins can see this too.\n\nYour profile, avatar and posts are visible to everyone who can view the forum. Messages are only visible to the people in the conversation. If someone reports a message, staff get a copy of it with its files.\n\nWe remember what you download while signed in, so you can review it and see new versions. Others only see the number of downloads.\n\nWe use cookies to keep you signed in, protect forms and remember light or dark mode. No ads, no tracking."],
        ] as $name => [$old, $new]) {
            // the versions before had a shorter privacy text
            $b2 = str_replace([' That goes for the pictures and files on them too.', ' and sees what is on it.'], ['', '.'], $old);
            $b1 = str_replace(' We only write to it about your account, and about your alerts if you ask for that.', '', $b2);
            if (in_array($db->val('SELECT value FROM {settings} WHERE name = ?', [$name]), [$old, $b2, $b1], true)) $db->update('settings', ['value' => $new], ['name' => $name]);
        }
        foreach (['boards' => [
            'Announcements, and what changed on the site.' => 'Announcements and site updates.',
            'New here? Tell us what you make.' => 'Introduce yourself.',
            'Anything that has nothing to do with games.' => 'Everything else.',
            'How things work here, and what is broken.' => 'Questions and problems with the site.',
            'Levels, mods and the tools that build them.' => 'Levels, mods and tools.',
            'Pixels, polygons and paint, finished or not.' => 'Pixel art, 3D models and drawings.',
            'Loops, effects and full soundtracks.' => 'Music and sound effects.',
            'Scripts, shaders, engines and small utilities.' => 'Scripts, shaders and engines.',
            'What is on your screen this week.' => 'What are you playing?',
            'Co-op nights, jams and people to build with.' => 'Find people to play or build with.',
            'Cartridges, floppies and fond memories.' => 'Retro games and consoles.',
            'Monthly briefs, entries and winners.' => 'Contests, entries and winners.',
        ], 'shelves' => [
            'Places to walk through, finished or half built.' => 'Maps, levels and worlds.',
            'Things with corners, for games and for printing.' => '3D models for games and printing.',
            'Sprites, tiles and small signs.' => 'Sprites, tiles and icons.',
            'Loops, effects and whole songs.' => 'Music, loops and effects.',
            'Code to drop into your own game.' => 'Code for your games.',
            'Letters you may use.' => 'Fonts you can use.',
            'How it is done, written down.' => 'Tutorials and how-tos.',
        ]] as $table => $words) foreach ($db->all("SELECT id, about FROM {{$table}}") as $x) if (isset($words[$x['about']])) $db->update($table, ['about' => $words[$x['about']]], ['id' => $x['id']]);
    },
];

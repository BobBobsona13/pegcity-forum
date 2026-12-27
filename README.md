# PegCity

A forum with news, resources, a gallery, profiles and an admin panel. Made by Beyondchat Team.

<!-- github -->
Demo: https://pegcity.beyondchat.org

![Front page](screenshots/front.png)

![Topic](screenshots/topic.png)

![Gallery](screenshots/gallery.png)

Download the zip from [Releases](https://github.com/BobBobsona13/pegcity-forum/releases).

<!-- /github -->
Needs PHP 8.1 or newer with pdo_mysql, mbstring, gd, fileinfo and intl, and MySQL 8 or MariaDB 10.6.

## Install

1. Create an empty database.
2. Upload everything inside `upload` to your site.
3. Open your site and fill in the form.

## Update

1. Back up your database and data folder.
2. Upload everything inside `upload` from the update package over the old files.
3. Open your site.

`config.php` and the data folder stay as they are.

## Licence

GPL-2.0, see `LICENSE`. The font (OFL) and the libraries in the admin panel (MIT) have their own licences, next to them in `assets`.

## nginx

```
location / { try_files $uri /index.php?$query_string; }
location ~ ^/(app|data)/ { deny all; }
location ~ ^/config { deny all; }
```

## Scheduled news

Scheduled news is published when someone visits. On quiet sites, add a cron job that opens `/ping` every five minutes.

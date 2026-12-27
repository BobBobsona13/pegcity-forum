<?php
// php .github/build.php : makes the zips in dist/.
chdir(dirname(__DIR__));
preg_match("/define\('TOWN', '([^']+)'\)/", file_get_contents('engine/index.php'), $m) || exit("no version in index.php\n");
$v = $m[1];
require_once 'engine/app/Core/Parcel.php';
$no = function (string $why) { fwrite(STDERR, "$why\n"); exit(1); };

$files = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator('engine', FilesystemIterator::SKIP_DOTS)) as $f) $files[] = strtr(substr($f->getPathname(), 7), '\\', '/');
$files = array_values(array_filter($files, fn ($f) => $f !== 'config.php' && $f !== Town\Core\Parcel::LIST && (!str_starts_with($f, 'data/') || $f === 'data/.htaccess')));
sort($files);

$list = [];
foreach ($files as $f) if (!str_starts_with(basename($f), '.')) $list[$f] = Town\Core\Parcel::mark("engine/$f");
$json = json_encode(['version' => $v, 'files' => $list], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);

@mkdir('dist');
foreach (['' => false, '-update' => true] as $name => $update) {
    $to = "dist/pegcity-$v$name.zip";
    if (is_file($to)) unlink($to);
    $z = new ZipArchive;
    $z->open($to, ZipArchive::CREATE | ZipArchive::EXCL) === true || $no("$to cannot be written");
    // the pictures in README.md are only for GitHub
    $z->addFromString('README.md', preg_replace('/<!-- github -->.*?<!-- \/github -->\R/s', '', file_get_contents('README.md')));
    foreach (['CHANGELOG.md', 'LICENSE'] as $f) $z->addFile($f, $f);
    foreach ($files as $f) if ($f !== 'index.php' && (!$update || ($f !== '.htaccess' && !str_starts_with($f, 'data/')))) $z->addFile("engine/$f", "upload/$f");
    // these two come last, so a site that is being unpacked over notices the new version when the rest is there
    $z->addFromString('upload/' . Town\Core\Parcel::LIST, $json);
    $z->addFile('engine/index.php', 'upload/index.php');
    for ($i = 0; $i < $z->numFiles; $i++) $z->setExternalAttributesIndex($i, ZipArchive::OPSYS_UNIX, 0100644 << 16);
    $n = $z->numFiles;
    $z->close() || $no("$to cannot be written");
    printf("%s  %s files, %.1f MB\n", $to, number_format($n), filesize($to) / 1048576);
}

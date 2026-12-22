from pathlib import Path
from zipfile import ZipFile, ZIP_DEFLATED
root=Path(__file__).resolve().parent.parent
backend=root/'backend'
sections=[(backend/x).read_text().split('declare(strict_types=1);',1)[1] for x in ('Store.php','selftest.php')]
schema=(backend/'schema.sql').read_text()
entry="""ini_set('display_errors','0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET' ||
    (strtolower((string)($_SERVER['HTTPS'] ?? '')) !== 'on' && (string)($_SERVER['SERVER_PORT'] ?? '') !== '443')) {
    http_response_code(403);
    echo json_encode(['error'=>'HTTPS GET required']);
    exit;
}
$root=realpath(__DIR__);
$parent=realpath(dirname(__DIR__));
if ($parent===false || $root===false || $parent===$root || !extension_loaded('pdo_sqlite')) {
    http_response_code(503);
    echo json_encode(['error'=>'Private directory or SQLite unavailable']);
    exit;
}
$schema=<<<'AIR_SCHEMA'
"""+schema+"""AIR_SCHEMA;
$checks=airSelfTest($schema,$parent);
$passed=count(array_filter($checks));
if ($passed!==count($checks) || count($checks)!==13) http_response_code(503);
echo json_encode(['suite'=>'Air backend slice 1','checks'=>$checks,'passed'=>$passed,'total'=>count($checks),'all_passed'=>$passed===13 && count($checks)===13],JSON_PRETTY_PRINT);
"""
out=root/'dist'
out.mkdir(exist_ok=True)
filename='air-backend-check-b5de92a1.php'
source='<?php\ndeclare(strict_types=1);\n'+'\n'.join(sections)+'\n'+entry
(out/filename).write_text(source)
with ZipFile(out/'Air-Backend-Slice-1.zip','w',ZIP_DEFLATED) as z:
    z.writestr(filename,source)
with ZipFile(out/'Air-Backend-Slice-1.zip') as z:
    assert z.namelist()==[filename] and z.testzip() is None
    assert z.read(filename)==source.encode()
print('Standalone HTTPS diagnostic ZIP validated.')

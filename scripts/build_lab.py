from pathlib import Path
import shutil
root=Path(__file__).resolve().parents[1]
backend=root/'backend'
lab=backend/'lab'
out=root/'dist'/'air-lab'
out.mkdir(parents=True,exist_ok=True)
for x in ('index.php','guard.php','lab.js'): shutil.copyfile(lab/x,out/x)
parts=['<?php\ndeclare(strict_types=1);\n']
for p in (lab/'guard.php',backend/'Store.php',backend/'CreativeRequests.php',backend/'SampleLedger.php',backend/'DemoIdentity.php',backend/'StaffConsole.php',backend/'CatalogSettings.php',backend/'WorkspaceInbox.php'):
    parts.append(p.read_text().split('declare(strict_types=1);',1)[1])
parts.append("$schema=<<<'AIR_SCHEMA'\n"+(backend/'schema.sql').read_text()+"AIR_SCHEMA;\n")
parts.append((lab/'api-entry.php').read_text().split('declare(strict_types=1);',1)[1])
(out/'api.php').write_text('\n'.join(parts))
verify_parts=parts[:-1]+[(lab/'verify-entry.php').read_text().split('declare(strict_types=1);',1)[1]]
(out/'verify.php').write_text('\n'.join(verify_parts))
identity_parts=parts[:-1]+[(lab/'verify-identity-entry.php').read_text().split('declare(strict_types=1);',1)[1]]
(out/'verify-identity.php').write_text('\n'.join(identity_parts))
staff_parts=parts[:-1]+[(lab/'verify-staff-entry.php').read_text().split('declare(strict_types=1);',1)[1]]
(out/'verify-staff.php').write_text('\n'.join(staff_parts))
management_parts=parts[:-1]+[(lab/'verify-management-entry.php').read_text().split('declare(strict_types=1);',1)[1]]
(out/'verify-management.php').write_text('\n'.join(management_parts))
release_parts=parts[:-1]+[(lab/'verify-release-entry.php').read_text().split('declare(strict_types=1);',1)[1]]
(out/'verify-release.php').write_text('\n'.join(release_parts))
print('Protected staging lab artifacts:',sorted(p.name for p in out.iterdir()))

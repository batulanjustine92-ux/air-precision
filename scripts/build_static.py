from pathlib import Path
from shutil import copyfile
root=Path(__file__).resolve().parents[1]
dest=root/'dist'
dest.mkdir(exist_ok=True)
copyfile(root/'web/index.html', dest/'index.html')
print('Built dist/index.html from the approved source.')

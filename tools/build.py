"""Build deterministic archives from a clean export. No host code or user data."""
import hashlib, json, re, sys, zipfile
from pathlib import Path
root=Path(__file__).resolve().parents[1]
out=Path(sys.argv[1]).resolve()
out.mkdir(parents=True,exist_ok=True)
app='six_product_check'
prefix='public/plugins/addon/'+app+'/'
files={}
for path in (root/prefix).rglob('*'):
    if path.is_symlink(): raise ValueError(path)
    if path.is_file():
        if path.suffix not in ('.php','.html','.js') or path.name.startswith('.'): raise ValueError(path)
        files[path.relative_to(root).as_posix()]=path.read_bytes()
for name in ['LICENSE','README.md','CHANGELOG.md','docs/INSTALLATION.md','tools/build.py','tests/check.php']:
    files[name]=(root/name).read_bytes()
def sha(b): return hashlib.sha256(b).hexdigest()
for name,b in files.items():
    if re.search(rb'/Us' rb'ers/|/priv' rb'ate/tmp/|BEGIN [A-Z ]+PRIVATE ' rb'KEY|gh[pousr]_' rb'[A-Za-z0-9]{30,}',b): raise ValueError(name)
def package(name,data):
    with zipfile.ZipFile(out/name,'w') as z:
        if name==app+'-1.0.0.zip': z.comment=files['LICENSE']
        for key,b in sorted(data.items()):
            item=zipfile.ZipInfo(key,(2026,12,27,0,0,0))
            item.create_system=3
            item.external_attr=0o100644<<16
            z.writestr(item,b,compress_type=zipfile.ZIP_DEFLATED,compresslevel=9)
    with zipfile.ZipFile(out/name) as z:
        assert z.testzip() is None and {k:z.read(k) for k in z.namelist()}==data
    print(sha((out/name).read_bytes()),name)
installed={key[len('public/plugins/'):]:val for key,val in files.items() if key.startswith(prefix)}
assert b"'version'=>'1.0.0'" in installed['addon/'+app+'/SixProductCheck.php']
manifest={'version':'1.0.0','files':{k:sha(b) for k,b in installed.items()}}
package(app+'.zip',{k[6:]:b for k,b in installed.items()})
installed['addon/'+app+'/v10-manifest.json']=json.dumps(manifest,sort_keys=True).encode()
package(app+'-1.0.0.zip',installed)
package('SixProductCheck-1.0.0-source.zip',{'SixProductCheck-1.0.0/'+k:b for k,b in files.items()})

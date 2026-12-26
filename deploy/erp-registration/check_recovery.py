import io, os, tarfile, tempfile
from pathlib import Path
from recovery import ROOTS, KEYFILE, restore

os.umask(0o077)
with tempfile.TemporaryDirectory() as tmp:
    base = Path(tmp)
    for root in ROOTS:
        (base / root).mkdir(parents=True)
    (base / KEYFILE).write_text('{"test":true}')
    receipt = base / ROOTS[1] / 'receipt'
    receipt.write_text('test')
    b = io.BytesIO()
    with tarfile.open(fileobj=b, mode='w:gz') as f:
        for root in ROOTS:
            f.add(base / root, arcname=root)
    assert restore(b.getvalue(), base) == 2
    for change in ('changed','missing','link'):
        if change == 'changed':
            receipt.write_text('other')
        elif change == 'missing':
            receipt.unlink()
        else:
            receipt.symlink_to(base / KEYFILE)
        try:
            restore(b.getvalue(), base)
        except ValueError:
            continue
        raise RuntimeError(change)
print('Stage restore + 3 negative checks OK')

import io, os, tarfile, tempfile
import ast, inspect, json, textwrap
import recovery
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
    # Exercise the actual injection with the surrounding job's destination variable.
    block = next(node.value for node in ast.walk(ast.parse(inspect.getsource(recovery.install)))
                 if isinstance(node, ast.Constant) and isinstance(node.value, str)
                 and node.value.startswith('    for registration_root'))
    body = (block % (ROOTS, KEYFILE, list(ROOTS))) + "'other']"
    def rooted(name):
        return base / name.lstrip('/')
    context = dict(folder=base / 'destination', Path=rooted, json=json,
                   ValueError=ValueError)
    exec(textwrap.dedent(body), context)
    assert context['folder'] == base / 'destination'
    assert context['private_paths'] == [*ROOTS, 'other']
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

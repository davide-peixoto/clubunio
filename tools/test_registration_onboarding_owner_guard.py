"""Exercise preflight guards without importing the Linux-only release runtime."""
import ast
import pathlib
import types
import unittest


class OwnerModeGuardTest(unittest.TestCase):
    def test_database_only_phase_is_dev_only(self):
        path = pathlib.Path(__file__).resolve().parents[1] / 'deploy/registration-onboarding-owner.py'
        tree = ast.parse(path.read_text())
        main = next(node for node in tree.body if isinstance(node, ast.FunctionDef) and node.name == 'main')
        # Stop before reading any payload or touching remote resources.
        cutoff = next(index for index, node in enumerate(main.body)
                      if isinstance(node, ast.Assign) and any(
                          isinstance(target, ast.Name) and target.id == 'payload'
                          for target in node.targets))
        main.body = main.body[:cutoff]
        module = ast.fix_missing_locations(ast.Module(body=[main], type_ignores=[]))
        namespace = {'os': types.SimpleNamespace(geteuid=lambda: 0)}
        exec(compile(module, str(path), 'exec'), namespace)
        for env, mode, permitted in [('prod', 'apply-db', False), ('stage', 'apply-db', False),
                                     ('dev', 'apply-db', True), ('prod', 'apply', True)]:
            with self.subTest(env=env, mode=mode):
                namespace['sys'] = types.SimpleNamespace(argv=['owner.py', env, mode, 'payload', 'pin'])
                if permitted:
                    namespace['main']()
                else:
                    with self.assertRaisesRegex(AssertionError, 'DEV-only'):
                        namespace['main']()


if __name__ == '__main__':
    unittest.main()

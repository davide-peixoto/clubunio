"""Stage and activate a surgical code overlay on the ClubUnio DEV Pi only."""

import argparse
import base64
import hashlib
import json
import os
from pathlib import Path
import re
import socket
import stat
import subprocess
import urllib.error
import urllib.request


BASE = "4c38b039"
VERIFIED_FINANCE = "54ff7a74"
VERIFIED_PARITY = "1fcf0e39"
APP = Path("/var/www/svs-laravel")
NAME = "20261213-clubunio-erpnext-pilot"
HOME = Path("/root/clubunio-releases/erpnext-pilot-dev-20261213")
PROBE = "deploy/erpnext-club-finance-dev/check-dev-provisioning.php"
ADDED_ROUTES = {"clubunio.erpnext-site.authorize", "clubunio.erpnext-site.open", "filament.clubunio.pages.club-finance"}
QUEUE_PATCHES = (
    "app/ClubUnio/Http/PlatformAdministrationController.php",
    "app/ClubUnio/Services/PlatformAdministrationService.php",
    "resources/views/clubunio/platform/index.blade.php",
)
FINANCE_PATCHES = (
    "app/ClubUnio/Pages/ErpNextConnection.php",
    "app/ClubUnio/Resources/ErpNextDocumentActions.php",
    "app/ClubUnio/Resources/MemberResource.php",
    "app/ClubUnio/Services/ErpNextClient.php",
    "app/ClubUnio/Services/ErpNextConfiguration.php",
    "app/ClubUnio/Services/ErpNextExpenseTransferService.php",
    "app/ClubUnio/Services/ErpNextInvoiceTransferService.php",
    "app/ClubUnio/Services/ErpNextMemberSyncService.php",
    "app/Providers/Filament/ClubUnioPanelProvider.php",
    "lang/de/erpnext.php",
    "lang/en/erpnext.php",
    "lang/de/erpnext_members.php",
    "lang/en/erpnext_members.php",
    "routes/clubunio-console.php",
)
PARITY_PATCHES = (
    "app/ClubUnio/Resources/ErpNextDocumentActions.php",
    "app/ClubUnio/Resources/InvoiceResource/Pages/ViewInvoice.php",
    "app/ClubUnio/Resources/Relations/SeasonFinanceActions.php",
    "app/ClubUnio/Services/ErpNextClient.php",
    "app/ClubUnio/Services/ErpNextExpenseTransferService.php",
    "app/ClubUnio/Services/InvoicePdfService.php",
    "lang/de/erpnext.php",
    "lang/en/erpnext.php",
    "routes/web.php",
)
ADD = (
    "app/ClubUnio/Http/ErpNextSiteController.php",
    "app/ClubUnio/Integrations/Accounting/ErpNextMemberLinks.php",
    "app/ClubUnio/Integrations/Accounting/ErpNextSiteLifecycle.php",
    "app/ClubUnio/Integrations/Accounting/ErpNextSiteRequests.php",
    "app/ClubUnio/Integrations/Accounting/ErpNextSites.php",
    "app/ClubUnio/Pages/ClubFinance.php",
    "app/ClubUnio/Services/AccountingBalances.php",
    "app/ClubUnio/Services/ClubFinanceOverview.php",
    "app/Console/Commands/ActivateErpNextDevSite.php",
    "app/Console/Commands/ProvisionErpNextDevSite.php",
    "app/Console/Commands/RegisterErpNextDevSite.php",
    "app/Console/Commands/SyncErpNextMembers.php",
    "config/clubunio-accounting-balances.php",
    "config/clubunio-erpnext-sites.php",
    "database/clubunio/2026_12_13_010000_erpnext_confirmed_balances.php",
    "database/clubunio/2026_12_13_100000_create_erpnext_sites.php",
    "database/clubunio/2026_12_13_100001_create_erpnext_member_links.php",
    "database/clubunio/2026_12_13_110000_create_erpnext_site_requests.php",
    PROBE,
    "lang/de/club_finance.php", "lang/en/club_finance.php",
    "lang/de/erpnext_provisioning.php", "lang/en/erpnext_provisioning.php",
    "resources/views/clubunio/pages/club-finance.blade.php",
)
ROUTE_EDITS = {
    "routes/api.php": (
        b"require __DIR__.'/clubunio-platform-monitoring-ingest.php';\n",
        br"""
Route::post('clubunio/erpnext-site/{site}/authorize', [\App\ClubUnio\Http\ErpNextSiteController::class, 'authorizeIdentity'])
    ->whereUuid('site')->middleware('throttle:erpnext-site-authorization')->name('clubunio.erpnext-site.authorize');
""", False,
    ),
    "routes/web.php": (
        b"// Interaction-driven heartbeat; no anonymous or background polling keep-alive.\n",
        br"""Route::get('/clubunio-erpnext-site/{tenant}/open', [\App\ClubUnio\Http\ErpNextSiteController::class, 'open'])
    ->middleware(['auth:clubunio', 'throttle:30,1'])->name('clubunio.erpnext-site.open');

""", True,
    ),
    "app/Providers/AppServiceProvider.php": (
        b"public function boot(): void\n    {\n",
        br"""        \Illuminate\Support\Facades\RateLimiter::for('erpnext-site-authorization', fn (\Illuminate\Http\Request $request) => [
            \Illuminate\Cache\RateLimiting\Limit::perMinute(600)->by('site:'.$request->route('site').':'.$request->ip()),
            \Illuminate\Cache\RateLimiting\Limit::perMinute(2400)->by('ip:'.$request->ip()),
        ]);
""", False,
    ),
}
PROTECTED = (".env", ".env.clubora-integrations.local", ".env.postgresql.local", "composer.json", "composer.lock",
             "bootstrap/cache/config.php", "bootstrap/cache/routes-v7.php")
SHARED = tuple(dict.fromkeys((*QUEUE_PATCHES, *FINANCE_PATCHES, *PARITY_PATCHES, *ROUTE_EDITS)))


def sha(data):
    return hashlib.sha256(data).hexdigest()


def source(data):
    return data.replace(b"\r\n", b"\n").replace(b"clubora.", b"clubunio.")


def run(command, folder=None, payload=None, php_user=False):
    if php_user:
        command = ["runuser", "-u", "www-data", "--"] + command
    result = subprocess.run(command, cwd=folder, input=payload, capture_output=True, timeout=600)
    if result.returncode:
        if HOME.is_dir() and os.geteuid() == 0:
            (HOME / "private-app-release-error.log").write_bytes(result.stdout + result.stderr)
        raise RuntimeError("ERP pilot release operation failed. See private release log.")
    return result.stdout


def build(path):
    new_files = {name: base64.b64encode(source(Path(name).read_bytes())).decode("ascii") for name in ADD}
    patches = []
    for start, end, files in [
        (BASE, [VERIFIED_FINANCE], FINANCE_PATCHES),
        (VERIFIED_FINANCE, [VERIFIED_PARITY], PARITY_PATCHES),
        (VERIFIED_FINANCE, [], QUEUE_PATCHES),
    ]:
        blob = subprocess.check_output(["git", "diff", "--no-ext-diff", "-U1", start, *end, "--", *files])
        patches.append(base64.b64encode(source(blob)).decode("ascii"))
    packed = json.dumps({"new": new_files, "patches": patches}, sort_keys=True).encode("ascii")
    path.write_bytes(packed)
    print(sha(packed))


def read_file(root, name):
    file = root / name
    return sha(file.read_bytes()) if file.is_file() else None


def identity():
    if os.geteuid() != 0 or socket.gethostname().split(".")[0] != "svs-pi-server":
        raise RuntimeError("Exact DEV Pi administration account required")
    os.umask(0o077)
    active = (APP / "current").resolve(strict=True)
    if active.parent != APP / "releases" or active.name == NAME:
        raise RuntimeError("Expected a separate current DEV release")
    return active


def change_environment(candidate):
    import pwd

    env = candidate / ".env"
    if env.is_symlink():
        raise RuntimeError("Expected candidate-private environment file")
    replacements = {
        "CLUBUNIO_ERPNEXT_SITES_ENABLED": "true",
        "CLUBUNIO_ERPNEXT_SITE_PROVISIONING_ENABLED": "true",
        "VIEW_COMPILED_PATH": str(candidate / "bootstrap/cache/erpnext-pilot-views"),
    }
    rows = env.read_text().splitlines()
    preserved = [row for row in rows if row.split("=", 1)[0] not in replacements]
    env.write_text("\n".join([*preserved, *(f"{key}={value}" for key, value in replacements.items())]) + "\n")
    folder = candidate / "bootstrap/cache/erpnext-pilot-views"
    folder.mkdir(mode=0o770)
    os.chown(folder, pwd.getpwnam("www-data").pw_uid, pwd.getpwnam("www-data").pw_gid)
    folder.chmod(0o770)


def preserve_config(active, candidate):
    # DEV injects the TLS hostname and loopback address pin into its verified
    # cache; building a new cache from source would lose that tunnel binding.
    script = r"""
$prior = require $argv[1].'/bootstrap/cache/config.php';
if (($prior['app']['url'] ?? null) !== 'https://dev.clubunio.ch' ||
    ($prior['database']['connections']['clubunio']['host'] ?? null) !== 'clubunio.com;hostaddr=127.0.0.1' ||
    ($prior['database']['connections']['clubunio']['database'] ?? null) !== 'clubunio_dev' ||
    ($prior['database']['connections']['clubunio']['sslmode'] ?? null) !== 'verify-full') {
    throw new LogicException('Unexpected active DEV config identity');
}
$move = function ($value) use (&$move, $argv) {
    if (is_array($value)) {
        return array_map($move, $value);
    }
    return is_string($value) && str_starts_with($value, $argv[1].'/')
        ? $argv[2].substr($value, strlen($argv[1]))
        : $value;
};
$candidate = $move($prior);
$candidate['database'] = $prior['database'];
$candidate['clubunio-erpnext-sites'] = ['enabled' => true, 'provisioning_enabled' => true];
$candidate['clubunio-accounting-balances'] = ['enabled' => false];
$candidate['view']['compiled'] = $argv[2].'/bootstrap/cache/erpnext-pilot-views';
file_put_contents($argv[2].'/bootstrap/cache/config.php', '<?php return '.var_export($candidate, true).';'.PHP_EOL, LOCK_EX);
"""
    run(["php", "-r", script, str(active), str(candidate)], candidate, php_user=True)


def routes(path):
    rows = json.loads(run(["php", "artisan", "route:list", "--json"], path, php_user=True))
    for row in rows:
        if re.fullmatch(r"(?:clubunio\.mobile\.)?generated::[A-Za-z0-9]{16}", row.get("name") or ""):
            row["name"] = row["name"].split("generated::", 1)[0] + "generated::"
    return {json.dumps(row, sort_keys=True) for row in rows if row.get("name") not in ADDED_ROUTES}, {
        row["name"] for row in rows if row.get("name") in ADDED_ROUTES
    }


def stage(path, pin):
    import pwd

    active = identity()
    packed = path.read_bytes()
    if sha(packed) != pin or len(packed) > 1024 * 1024:
        raise RuntimeError("Unverified release overlay")
    manifest = json.loads(packed)
    if set(manifest["new"]) != set(ADD) or len(manifest["patches"]) != 3:
        raise RuntimeError("Overlay file set differs")
    candidate = APP / "releases" / NAME
    if candidate.exists() or candidate.is_symlink():
        raise RuntimeError("Candidate path already exists")
    watched = (*PROTECTED, *SHARED, *ADD)
    before = {name: read_file(active, name) for name in watched}
    if any(before[name] is not None for name in ADD):
        raise RuntimeError("A planned new file already exists in the current DEV release")
    run(["/bin/cp", "-a", "--reflink=auto", str(active) + "/.", str(candidate)])
    windows_endings = []
    for name in SHARED:
        file = candidate / name
        if file.is_symlink():
            raise RuntimeError("Shared release source is a symlink")
        raw = file.read_bytes()
        if b"\r\n" in raw:
            windows_endings.append(file)
            file.write_bytes(raw.replace(b"\r\n", b"\n"))
    for encoded in manifest["patches"]:
        patch = base64.b64decode(encoded, validate=True)
        run(["git", "apply", "--check", "--whitespace=nowarn", "-"], candidate, patch)
        run(["git", "apply", "--whitespace=nowarn", "-"], candidate, patch)
    for name, (needle, text, before_needle) in ROUTE_EDITS.items():
        file = candidate / name
        raw = file.read_bytes()
        if raw.count(needle) != 1 or text in raw:
            raise RuntimeError("Cannot apply scoped DEV route or limiter addition")
        file.write_bytes(raw.replace(needle, text + needle if before_needle else needle + text, 1))
    for file in windows_endings:
        file.write_bytes(file.read_bytes().replace(b"\n", b"\r\n"))
    for name in SHARED:
        original = (active / name).stat()
        os.chown(candidate / name, original.st_uid, original.st_gid)
        (candidate / name).chmod(stat.S_IMODE(original.st_mode))
    owner = pwd.getpwnam("admin")
    web = pwd.getpwnam("www-data")
    for name, encoded in manifest["new"].items():
        target = candidate / name
        if not target.parent.exists():
            target.parent.mkdir(parents=True, mode=0o750)
            os.chown(target.parent, owner.pw_uid, web.pw_gid)
            target.parent.chmod(0o750)
        target.write_bytes(base64.b64decode(encoded, validate=True))
        os.chown(target, owner.pw_uid, web.pw_gid)
        target.chmod(0o640)
    for name in (*ADD, *SHARED):
        run(["php", "-l", name], candidate)
    change_environment(candidate)
    preserve_config(active, candidate)
    run(["php", "artisan", "route:cache"], candidate, php_user=True)
    (candidate / "bootstrap/cache/routes-v7.php").chmod(0o640)
    run(["php", "artisan", "view:cache"], candidate, php_user=True)
    before_routes, prior_added = routes(active)
    new_routes, added = routes(candidate)
    if prior_added or added != ADDED_ROUTES or before_routes != new_routes:
        raise RuntimeError("Candidate changed an unrelated route")
    native = json.loads(run(["php", PROBE, "--dev-rollback", str(candidate), str(candidate)], candidate, php_user=True))
    if native.get("rolled_back") is not True or native.get("unbound_rejected") is not True:
        raise RuntimeError("Native DEV rehearsal did not pass")
    summary = {"active": str(active), "candidate": str(candidate), "before": before, "artifact": pin, "native": native}
    (HOME / "app-stage.json").write_text(json.dumps(summary))
    print(json.dumps({"candidate": str(candidate), **native}))


def switch(pin):
    active = identity()
    evidence = json.loads((HOME / "app-stage.json").read_text())
    candidate = APP / "releases" / NAME
    if (evidence.get("artifact") != pin or evidence.get("active") != str(active)
            or evidence.get("candidate") != str(candidate)
            or any(read_file(active, name) != value for name, value in evidence["before"].items())):
        raise RuntimeError("Current DEV release has changed since verification")
    link = APP / ".erpnext-pilot-switch"
    link.symlink_to(candidate, target_is_directory=True)
    link.replace(APP / "current")
    try:
        run(["systemctl", "reload", "php8.3-fpm"])
        with urllib.request.urlopen("https://dev.clubunio.ch/up", timeout=15) as response:
            if response.status != 200 or response.url != "https://dev.clubunio.ch/up":
                raise RuntimeError("DEV health check did not pass")
    except Exception:
        link.symlink_to(active, target_is_directory=True)
        link.replace(APP / "current")
        run(["systemctl", "reload", "php8.3-fpm"])
        raise
    print(json.dumps({"current": str(candidate), "previous": str(active), "dev_health": 200}))


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("operation", choices=["build", "stage", "switch"])
    parser.add_argument("file", type=Path)
    parser.add_argument("--sha256")
    options = parser.parse_args()
    if options.operation == "build":
        build(options.file)
    elif options.operation == "stage":
        stage(options.file, options.sha256)
    else:
        switch(options.sha256)

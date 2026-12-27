"""Apply once to the existing ClubUnio Stage 253 access implementation."""
from pathlib import Path
import subprocess
import sys

root = Path(sys.argv[1]).resolve()
assert root.name in ("ClubUnioStage", "ClubUnio")
files = {}
def edit(path, old, new):
    p = root / path
    text = files.get(p, p.read_text(encoding="utf-8"))
    if text.count(old) != 1:
        raise ValueError((path, old))
    files[p] = text.replace(old, new)

svc = "app/ClubUnio/Services/ErpAccess.php"
ctrl = "app/ClubUnio/Http/ErpAccessController.php"
pilot = "app/ClubUnio/Http/StageErpNextPilotController.php"
view = "resources/views/clubunio/erp-access.blade.php"
edit(svc, "    private static function db()", """    public const MODULES = ['office','bookkeeper','admin','sales','purchase','stock','projects','manufacturing','quality','assets','erp_admin'];

    public static function selected(object $row): array
    {
        return isset($row->module_roles) ? explode(',', $row->module_roles)
            : ($row->profile === 'none' ? [] : [$row->profile]);
    }

    private static function db()""")
edit(svc, "        return $grant &&", """        if ($grant && $tenant === 253) {
            $roles = self::selected($grant);
            if (!$roles || array_diff($roles, self::MODULES)
                || (in_array('erp_admin', $roles, true) && !self::manager($tenant, $account))) return null;
        }
        return $grant &&""")
edit(svc,"int $version): void","int $version, ?array $modules = null): void")
edit(svc,"$profile,$version) {","$profile,$version,$modules) {")
edit(svc,"['m.id','a.active']","['m.id','m.role','a.active']")
edit(svc,"            abort_unless($member,404);","""            abort_unless($member,404);
            $extra = [];
            if ($modules !== null) {
                abort_unless($tenant === 253 && !array_diff($modules, self::MODULES), 403);
                abort_if(in_array('erp_admin', $modules, true) && $member->role !== 'admin', 403);
                $modules = array_values(array_intersect(self::MODULES, $modules));
                // Preserve the existing single Keycloak client mapping. ERP reads the exact set.
                $profile = !$modules ? 'none' : (in_array('admin', $modules, true) ? 'admin'
                    : (in_array('bookkeeper', $modules, true) ? 'bookkeeper' : 'office'));
                $extra = ['module_roles' => $modules ? implode(',', $modules) : null];
            }""")
edit(svc,"if ($old && $old->profile===$profile", "if ($modules === null && isset($old->module_roles)) {\n                abort_if($profile !== 'none',409);\n                $extra = ['module_roles'=>null];\n            }\n            if ($old && ($modules === null || self::selected($old)===$modules) && $old->profile===$profile")
edit(svc,"updateOrInsert($key,[","updateOrInsert($key,$extra+[")
edit(svc,"'before_role'=>$old->profile ?? 'none','after_role'=>$profile","'before_role'=>$old->module_roles ?? $old->profile ?? 'none','after_role'=>$extra['module_roles'] ?? $profile")
edit(svc,"'version'=>(int)$row->version,'state'", """'roles'=>$profile==='none' ? [] : self::selected($row),
                'version'=>(int)$row->version,'state'""")
edit(pilot,"if ($request->boolean('versioned')) $data['version']=(int)$grant->version;", """if ($request->boolean('versioned')) {
            $data['version']=(int)$grant->version;
            $data['roles']=ErpAccess::selected($grant);
        }""")
edit(ctrl,"            $sub=ErpAccess::subject", """            if ($tenant === 253) {
                $grant = ErpAccess::grant($tenant, (int)$person->id);
                $person->modules = $grant ? ErpAccess::selected($grant) : [];
            }
            $sub=ErpAccess::subject""")
edit(ctrl,"'profile'=>'required|in:none,office,bookkeeper,admin'", """'modules'=>'sometimes|array|max:11','modules.*'=>'string|distinct|in:'.implode(',',ErpAccess::MODULES),
            'profile'=>'required|in:none,office,bookkeeper,admin'""")
edit(ctrl,"(int)$input['version']);","(int)$input['version'],\n            $tenant === 253 && $request->has('module_form') ? ($input['modules'] ?? []) : null);")
edit(view,'<select name="profile"',"""@if($tenant===253)
<fieldset style="border:0;padding:0;min-width:0">
<legend class="muted">{{ trans('erp_access.change',['name'=>$person->display_name]) }}</legend>
<input type="hidden" name="module_form" value="1"><input type="hidden" name="profile" value="none">
@foreach(\\App\\ClubUnio\\Services\\ErpAccess::MODULES as $module)
@if($module!=='erp_admin'||$person->role==='admin')
<label style="display:block;padding:3px 0"><input type="checkbox" name="modules[]" style="width:auto;accent-color:#164b8a" value="{{ $module }}"
 @checked(in_array($module,$person->modules,true)) @disabled(!$person->linked)> {{ trans('erp_access.'.$module) }}</label>
@endif
@endforeach
</fieldset>
@else
<select name="profile" """.rstrip())
edit(view,"</select>","</select>\n@endif")
edit(view,"row.elements.profile.value!=='none'", """row.querySelector('input[type=checkbox]:checked')||row.elements.profile.value!=='none'""")
edit(view,"trans('erp_access.intro')","trans($tenant===253?'erp_access.modules_intro':'erp_access.intro')")
edit(view,"trans('erp_access.note')","trans($tenant===253?'erp_access.modules_note':'erp_access.note')")
for lang,labels in {
"de":["Vertrieb","Einkauf","Lager","Projekte","Fertigung","Qualität","Anlagen","ERP-Administration","Wähle pro Person eine oder mehrere Rollen. Ohne Auswahl wird der Zugriff entzogen.","Nur Vereinsadmins dürfen die ERP-Administration erhalten. Sie umfasst Einrichtung und alle Fachmodule des eigenen Vereins. Finanzleitung bleibt eine eigene Rolle."],
"en":["Sales","Purchasing","Stock","Projects","Manufacturing","Quality","Assets","ERP administration","Choose one or more roles per person. Clear all roles to revoke access.","Only club administrators may receive ERP administration. It includes setup and all business modules for this club. Finance manager remains separate."]
}.items():
    keys="sales purchase stock projects manufacturing quality assets erp_admin modules_intro modules_note".split()
    edit("lang/"+lang+"/erp_access.php","return [","return [\n"+"\n".join(f"    '{k}' => '{v}'," for k,v in zip(keys,labels)))
for p,text in files.items():
    subprocess.run(["php","-l"],input=text.encode(),check=True)
for p,text in files.items():
    p.write_text(text,encoding="utf-8")

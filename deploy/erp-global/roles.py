def roles(env,app,add,c,v):
    def change(name,pairs):
        path=app/name
        b=path.read_text()
        for key,val in pairs:
            assert b.count(key)==1,key
            b=b.replace(key,val)
        add(name,name,b.encode())
    key="        $manager=$site && self::members($id)->where('m.account_id',$account)->where('m.role','admin')->exists();"
    pairs=[(key,key+"""
        $support=GlobalErp::manages($request,$account,$id);
        $manager=$manager || $support;"""),
        ("$request->input('action')==='roles'","($request->input('action')==='roles' || $request->post('erp_roles')==='roles')"),
        ("$roles,$site,$data,$pilot) {","$roles,$site,$data,$pilot,$support,$request) {"),
        ("                if ($pilot) {\n                    ErpAccess::change", """                if ($support) {
                    abort_unless($target!==$account && GlobalErp::manages($request,$account,$id)
                        && (string)GlobalErp::current()['version']===$request->post('support_version'),403);
                    GlobalErp::recordRoles($target,$roles);
                }
                if ($pilot) {
                    ErpAccess::change"""),
        ("                } else {\n                    $db->selectOne('select clubunio.erp_assign", """                } elseif ($support) {
                    $db->selectOne('select clubunio.erp_support_assign(?,?,?::uuid,?,?::text[])',
                        [$account,$id,$site[1],$target,'{'.implode(',',$roles).'}'],false);
                    abort_if($roles && !self::grant($id,$target,$site),403);
                } else {
                    $db->selectOne('select clubunio.erp_assign"""),
        ("'licensed','canOpen','manager','people','backup'","'licensed','canOpen','manager','people','backup','support'")]
    if 'private static function site(' in (app/c/'PlatformErp.php').read_text():
        pairs.append(('private static function site(','public static function site('))
    change(c+'PlatformErp.php',pairs)
    key="if (!$request->isMethod('post') || PlatformErp::pilot((int)$id)"
    name=c+'ErpMasterController.php'
    edits=[(key,key+" || $request->post('erp_roles')==='roles'")]
    if 'support_op' not in (app/name).read_text():
        k='        abort_unless($state,403);'
        edits.append((k,k+"""
        if (in_array($request->post('support_op'),['support_start','support_end'],true)) {
            return GlobalErp::action($request,$actor,$tenant);
        }"""))
    change(name,edits)
    change(v+'erp-panel.blade.php',[
        ('@elseif($site)','@elseif($site && !$support)'),
        ('@if($manager)',"""@if($support)<h2>{{ __('global_erp.mode') }} · {{ $tenant->name }}</h2>@endif
@if($manager)"""),
        ('name="action" value="roles">','''name="erp_roles" value="roles">
@if($support)<input type="hidden" name="support_version" value="{{ \\App\\ClubUnio\\Http\\GlobalErp::current()['version'] }}">@endif''')])
    if env=='stage':
        change('app/ClubUnio/Services/ErpAccess.php',[('&& self::manager($tenant,$actor) && in_array($profile',
            '&& (self::manager($tenant,$actor) || (request()->routeIs("clubunio.platform.erp-master") && request()->post("erp_roles")==="roles" && \\App\\ClubUnio\\Http\\GlobalErp::manages(request(),$actor,$tenant))) && in_array($profile')])

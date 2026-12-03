"""Build a hash-bound source release, preserving native-only source additions."""
import base64,difflib,hashlib,json,pathlib,shlex,subprocess,sys

PATCH_BASE='2c379b438f16a1e69f99505313095f5018cef26f'

MODIFIED=['app/ClubUnio/Mobile/MobileAccess.php','app/ClubUnio/Resources/MemberResource.php','app/ClubUnio/Mobile/MobileMemberData.php','app/ClubUnio/Http/PortalController.php','resources/views/clubunio/portal/members.blade.php','routes/web.php','lang/de/association.php','lang/en/association.php']
NEW=['app/ClubUnio/Services/MemberAhvAccess.php','resources/views/clubunio/portal/member-association.blade.php','routes/clubunio-member-association.php','tools/member-ahv-native-qa.php']

def main():
    env=sys.argv[1];assert env in ['dev','stage','prod'];dev=env=='dev'
    work=pathlib.Path('storage/framework/testing/member-ahv-20261203');dest=work/('release-'+env+'.json')
    work.mkdir(parents=True,exist_ok=True)
    prior=json.loads(dest.read_text()) if '--refresh' in sys.argv else None
    host='admin@svs-pi-server' if dev else 'root@vps.clubunio.com'
    root='/var/www/svs-laravel/current' if dev else '/home/runcloud/webapps/ClubUnio'+env.capitalize()
    read="import pathlib,json,base64; r=pathlib.Path("+repr(root)+"); names="+repr(MODIFIED+NEW)+"; print(json.dumps({n:base64.b64encode((r/n).read_bytes()).decode() if (r/n).is_file() else None for n in names}))"
    command=('sudo -n ' if dev else '')+'python3 -c '+shlex.quote(read)
    p=subprocess.run(['ssh','-o','BatchMode=yes',host,command],capture_output=True,check=True)
    before=json.loads(p.stdout); files={};hashes={}
    for name in MODIFIED+NEW:
        original=base64.b64decode(before[name]).replace(b'\r\n',b'\n') if before[name] is not None else None
        hashes[name]=hashlib.sha256(base64.b64decode(before[name])).hexdigest() if before[name] is not None else None
        local=pathlib.Path(name).read_bytes().replace(b'\r\n',b'\n').decode().replace('clubora.','clubunio.')
        if prior and name in prior['files']:
            assert original==base64.b64decode(prior['files'][name]), 'Concurrent change since last source release: '+name
            files[name]=base64.b64encode(local.encode() if name in NEW else original).decode()
            continue
        if name == 'app/ClubUnio/Mobile/MobileAccess.php':
            content=original.decode()
            needed='use App\\ClubUnio\\Services\\ModulePermissionService;\n'
            if needed not in content:
                anchor='use App\\ClubUnio\\Services\\MemberAccessService;\n'
                assert content.count(anchor)==1
                content=content.replace(anchor,anchor+needed,1)
        elif name in NEW:
            assert original is None,'New source already exists: '+name
            content=local
        else:
            base=subprocess.check_output(['git','show',PATCH_BASE+':'+name]).decode().replace('\r\n','\n').replace('clubora.','clubunio.')
            content=original.decode()
            for tag,a,b,c,d in reversed(list(difflib.SequenceMatcher(None,base.splitlines(True),local.splitlines(True)).get_opcodes())):
                if tag=='equal':continue
                old=''.join(base.splitlines(True)[a:b]);new=''.join(local.splitlines(True)[c:d])
                if not old:
                    contexts=[''.join(base.splitlines(True)[max(0,a-width):a])for width in range(1,6)]
                    context=next((s for s in contexts if s and content.count(s)==1),None)
                    assert context, 'Insertion context mismatch: '+name
                    content=content.replace(context,context+new,1)
                else:
                    if content.count(old)!=1:
                        # Preserve native photo actions on a shared changed line.
                        prefix=0
                        while prefix<min(len(old),len(new)) and old[prefix]==new[prefix]:prefix+=1
                        suffix=0
                        while suffix<min(len(old)-prefix,len(new)-prefix) and old[-suffix-1]==new[-suffix-1]:suffix+=1
                        left=old[max(0,prefix-50):prefix];right=old[len(old)-suffix:len(old)-suffix+50] if suffix else ''
                        needle=left+old[prefix:len(old)-suffix if suffix else len(old)]+right
                        replacement=left+new[prefix:len(new)-suffix if suffix else len(new)]+right
                        assert needle and content.count(needle)==1,'Native patch context mismatch: '+name
                        content=content.replace(needle,replacement,1)
                    else:content=content.replace(old,new,1)
        files[name]=base64.b64encode(content.encode()).decode()
    dest.write_text(json.dumps({'target':env,'before':hashes,'files':files,'source_commit':subprocess.check_output(['git','rev-parse','HEAD']).decode().strip()}))
    print(json.dumps({'target':env,'files':len(files),'manifest':str(dest),'sha256':hashlib.sha256(dest.read_bytes()).hexdigest()}))

if __name__=='__main__':main()

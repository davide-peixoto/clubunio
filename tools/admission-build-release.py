"""Prepare only a DEV delta, preserving native-only changes through a checked three-way merge."""
import base64, hashlib, json, pathlib, shlex, subprocess, tempfile

MODIFIED = ['app/ClubUnio/'+p for p in ['Api/ApiDocumentation.php','Http/ApiDocumentationController.php',
    'Http/RegistrationPortalController.php', 'Mobile/MobileRegistrationController.php', 'Mobile/MobileRegistrationData.php',
    'Mobile/MobileRegistrationRoutes.php', 'Mobile/MobileTeamsData.php', 'Models/Registration.php', 'Pages/ContributionPreview.php',
    'Resources/ProfileUi.php', 'Resources/RegistrationResource.php', 'Resources/RegistrationResource/Pages/ListRegistrations.php', 'Services/BexioInvoiceTransferService.php', 'Services/BexioSandboxDispatchService.php',
    'Services/ContributionDecisionService.php', 'Services/ContributionInvoiceService.php', 'Services/ErpNextInvoiceTransferService.php',
    'Services/InvoiceWorkflowService.php', 'Services/MessageEventCatalog.php', 'Services/ModulePermissionService.php',
    'Services/PermissionCatalog.php', 'Services/RegistrationAcceptanceService.php', 'Services/RegistrationDataService.php',
    'Services/RegistrationMessageService.php', 'Services/RegistrationReviewService.php']] + ['routes/web.php', 'lang/message-templates/en.php','resources/views/clubunio/api-docs.blade.php','resources/views/clubunio/portal/shell.blade.php','public/css/clubunio-workflows.css']
NEW = ['app/ClubUnio/'+p for p in ['Mobile/MobileAdmissionDocumentation.php','Models/RegistrationProcess.php','Models/RegistrationTrial.php','Models/RegistrationTrialFeedback.php',
    'Resources/AdmissionContributionActions.php','Resources/RegistrationProcessActions.php', 'Services/AdmissionContributionService.php',
    'Services/RegistrationProcessForms.php','Services/RegistrationProcessService.php','Services/AdmissionLegacyMigrationService.php']] + [
    'database/clubunio/2026_12_03_020000_registration_process.php','database/clubunio/2026_12_03_020010_admission_contributions.php',
    'database/clubunio/2026_12_03_020020_admission_invoice_snapshots.php',
    'lang/de/admission_contributions.php','lang/en/admission_contributions.php','lang/de/registration_process.php','lang/en/registration_process.php',
    'resources/views/clubunio/registration-process.blade.php','resources/views/clubunio/portal/registration-process.blade.php',
    'resources/views/clubunio/portal/registration-trial-form.blade.php','tools/admission-native-qa.php','tools/admission-legacy-migration.php']
TABLES=['registration_process_policies','registration_process_options','registration_processes','registration_trials',
    'registration_trial_feedback','registration_process_events','admission_contribution_policies','admission_contribution_terms']

def main():
    dest=pathlib.Path('storage/framework/testing/admission-20261203'); dest.mkdir(parents=True,exist_ok=True)
    root='/var/www/svs-laravel/current'
    read='import pathlib,json,base64; r=pathlib.Path('+repr(root)+'); names='+repr(MODIFIED+NEW)+'; print(json.dumps({"root":str(r.resolve()),"files":{n:base64.b64encode((r/n).read_bytes()).decode() if (r/n).is_file() else None for n in names}}))'
    result=subprocess.run(['ssh','-o','BatchMode=yes','admin@svs-pi-server','sudo -n python3 -c '+shlex.quote(read)],capture_output=True,check=True)
    native=json.loads(result.stdout); before=native['files']; files={}; hashes={}
    prior=json.loads((dest/'source.json').read_text()) if (dest/'source.json').exists() else None
    approvals=json.loads((dest/'merge-approvals.json').read_text()) if (dest/'merge-approvals.json').exists() else {}
    conflicts={};canonical={}
    for name in MODIFIED+NEW:
        original=base64.b64decode(before[name]) if before[name] is not None else None
        hashes[name]=hashlib.sha256(original).hexdigest() if original is not None else None
        local=pathlib.Path(name).read_bytes().replace(b'\r\n',b'\n').replace(b'clubora.',b'clubunio.')
        if name in NEW:
            assert original is None or (prior and (original==base64.b64decode(prior['files'][name]) or hashlib.sha256(original).hexdigest()==prior['before'][name])), 'Concurrent new source change: '+name
            content=local
        else:
            assert original is not None, 'Missing native baseline: '+name
            base=subprocess.check_output(['git','show','HEAD:'+name]).replace(b'\r\n',b'\n').replace(b'clubora.',b'clubunio.')
            if name=='routes/web.php':
                # Only this task's route delta; other chats may be editing the same registry.
                base=subprocess.check_output(['git','show','7eaa0a9f:routes/web.php']).replace(b'\r\n',b'\n').replace(b'clubora.',b'clubunio.')
                added=[line for line in local.splitlines(True) if b"->name('clubunio.portal.registration.process" in line]
                assert len(added)==2
                anchor=next(line for line in base.splitlines(True) if b"->name('clubunio.portal.registration');" in line)
                local=base.replace(anchor,b''.join(added)+anchor,1)
            canonical[name]=base64.b64encode(local).decode()
            if prior and prior.get('canonical',{}).get(name) and original==base64.b64decode(prior['files'][name]):base=base64.b64decode(prior['canonical'][name])
            with tempfile.TemporaryDirectory() as tmp:
                paths=[pathlib.Path(tmp)/n for n in ['native','base','local']]
                for p,data in zip(paths,[original.replace(b'\r\n',b'\n'),base,local]):p.write_bytes(data)
                merge=subprocess.run(['git','merge-file','--stdout',*[str(p) for p in paths]],capture_output=True)
                if merge.returncode:
                    (dest/(pathlib.Path(name).name+'.conflict')).write_bytes(merge.stdout)
                    candidate=subprocess.run(['git','merge-file','--theirs','--stdout',*[str(p) for p in paths]],capture_output=True,check=True).stdout
                    (dest/(pathlib.Path(name).name+'.candidate')).write_bytes(candidate)
                    review={'native_sha256':hashlib.sha256(original).hexdigest(),'local_sha256':hashlib.sha256(local).hexdigest(),'candidate_sha256':hashlib.sha256(candidate).hexdigest()}
                    if approvals.get(name)!=review:conflicts[name]=review
                    content=candidate
                else:content=merge.stdout
        files[name]=base64.b64encode(content).decode()
    if conflicts:
        print(json.dumps({'unapproved_merges':conflicts}));return
    manifest={'target':'dev','root':native['root'],'before':hashes,'files':files,'canonical':canonical,'base_commit':subprocess.check_output(['git','rev-parse','HEAD']).decode().strip()}
    (dest/'source.json').write_text(json.dumps(manifest))
    php='require "vendor/autoload.php"; $sql=[]; foreach (["2026_12_03_020000_registration_process.php","2026_12_03_020010_admission_contributions.php"] as $name) { $m=require "database/clubunio/".$name; $sql[]=$m->sql(); } echo json_encode($sql,JSON_THROW_ON_ERROR);'
    sqls=json.loads(subprocess.check_output(['php','-r',php]))
    ddl="BEGIN;\nDO $$ BEGIN IF current_database()<>'clubunio_dev' THEN RAISE EXCEPTION 'Unexpected target'; END IF; END $$;\n"+'\n'.join(sqls).replace('clubora.','clubunio.')
    ddl+='\nREVOKE ALL ON '+','.join('clubunio.'+t for t in TABLES)+' FROM PUBLIC;\n'
    ddl+='GRANT SELECT,INSERT,UPDATE,DELETE ON '+','.join('clubunio.'+t for t in TABLES)+' TO clubunio_dev_app;\n'
    ddl+='GRANT USAGE,SELECT ON SEQUENCE '+','.join('clubunio.'+t+'_id_seq' for t in TABLES)+' TO clubunio_dev_app;\n'
    for name in ['2026_12_03_020000_registration_process','2026_12_03_020010_admission_contributions']:
        ddl+="INSERT INTO clubunio.migrations(migration,batch) SELECT '"+name+"',coalesce(max(batch),0)+1 FROM clubunio.migrations;\n"
    ddl+='COMMIT;\n';(dest/'migration.sql').write_bytes(ddl.encode())
    follow=json.loads(subprocess.check_output(['php','-r','require "vendor/autoload.php"; $m=require "database/clubunio/2026_12_03_020020_admission_invoice_snapshots.php"; echo json_encode($m->sql(),JSON_THROW_ON_ERROR);']))
    follow="BEGIN;\nDO $$ BEGIN IF current_database()<>'clubunio_dev' THEN RAISE EXCEPTION 'Unexpected target'; END IF; END $$;\n"+follow.replace('clubora.','clubunio.')
    follow+='\nREVOKE ALL ON clubunio.admission_invoice_snapshots FROM PUBLIC;\nGRANT SELECT,INSERT ON clubunio.admission_invoice_snapshots TO clubunio_dev_app;\nGRANT USAGE,SELECT ON SEQUENCE clubunio.admission_invoice_snapshots_id_seq TO clubunio_dev_app;\n'
    follow+="INSERT INTO clubunio.migrations(migration,batch) SELECT '2026_12_03_020020_admission_invoice_snapshots',coalesce(max(batch),0)+1 FROM clubunio.migrations;\nCOMMIT;\n"
    (dest/'snapshots.sql').write_bytes(follow.encode())
    print(json.dumps({'target':'dev','files':len(files),'manifest':str(dest/'source.json'),'sha256':hashlib.sha256((dest/'source.json').read_bytes()).hexdigest(),'ddl_sha256':hashlib.sha256(ddl.encode()).hexdigest()}))

if __name__=='__main__':main()

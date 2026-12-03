"""Source-only inventory: no database, credentials, member rows or browser content."""
import hashlib,json,pathlib,re,collections

def inventory(root):
    rows=[]
    paths=set((root/'app/ClubUnio/Resources').rglob('*.php'))|set((root/'app/ClubUnio/Pages').rglob('*.php'))|set((root/'app/Livewire/ClubUnio').rglob('*.php'))
    for path in sorted(paths):
        text=path.read_text(encoding='utf-8-sig');name=path.relative_to(root).as_posix()
        parent=re.search(r'\bclass\s+\w+\s+extends\s+([\\\w]+)',text)
        parent=parent[1]if parent else None
        family='action_or_resource_definition'
        if parent=='DossierViewRecord':family='shared_detail_refresh'
        elif parent in ['ListRecords','ManageRecords']:family='resource_table'
        elif '/Relations/' in name:family='relation_table_or_helper'
        elif '/Pages/' in name:family='page_or_page_helper'
        elif '/Livewire/' in name:family='workspace_component'
        rows.append({'path':name,'sha256':hashlib.sha256(path.read_bytes()).hexdigest(),'family':family,'parent':parent,
            'mutation_wrappers':text.count('FormMutation::run('),'action_callbacks':len(re.findall(r'->(?:action|using)\(',text)),
            'refresh_signals':sorted(set(re.findall(r'\b(?:refreshDisplayedRecord|refreshDossierRecord|refreshFormData|flushCachedTableRecords|resetTable|refreshCalendar|refreshSeasonFinance|financeLinesChanged|refreshFinancialDossier)\b',text))),
            'redirects':len(re.findall(r'->redirect\(',text))})
    return {'source_only':True,'files_scanned':len(rows),'families':dict(collections.Counter(x['family']for x in rows)),'files':rows}

if __name__=='__main__':
    root=pathlib.Path(__file__).resolve().parents[1];result=inventory(root)
    dest=root/'deploy/evidence/ui-refresh-source-inventory-20261203.json';dest.write_text(json.dumps(result,indent=2)+'\n')
    print(json.dumps({k:result[k]for k in ['source_only','files_scanned','families']}))

import importlib.util, pathlib, unittest

spec=importlib.util.spec_from_file_location('reconcile',pathlib.Path(__file__).parents[2]/'tools/association-reconcile.py')
r=importlib.util.module_from_spec(spec);spec.loader.exec_module(r)

class ReconcileTest(unittest.TestCase):
    def member(self,**kw):
        return dict(id=1,first_name='Synthetic',last_name='Fixture',birth_date='2000-01-02',row_version='a'*64,**kw)
    def source(self,**kw):
        return {('synthetic','fixture','2000-01-02'):[('players',2,dict(Vorname='Synthetic',Name='Fixture',Geburtsdatum='02.01.2000',**kw))]}
    def test_fill_only_blank(self):
        p,_,_,_=r.reconcile([self.member(email='kept@example.test',street='Existing',postal_code='1234')],self.source(**{'Passnummer':'123','E-Mail Privat':'source@example.test','Strasse':'Different','PLZ':'4567','Ort':'Elsewhere'}))
        self.assertEqual({'pass_number':'123'},p[0]['fill'])
    def test_ambiguous_members(self):
        a=self.member();b=dict(a,id=2)
        self.assertEqual([],r.reconcile([a,b],self.source(Passnummer='123'))[0])
    def test_existing_identifier_conflict_blocks_entire_record(self):
        self.assertEqual([],r.reconcile([self.member(pass_number='456')],self.source(Passnummer='123',PersonID='999'))[0])
    def test_duplicate_name_and_birth_date_needs_existing_identifier(self):
        a=self.member(pass_number='123');b=dict(self.member(),id=2)
        plan=r.reconcile([a,b],self.source(Passnummer='123',PersonID='999'))[0]
        self.assertEqual(1,plan[0]['member_id']);self.assertEqual({'sfv_person_id':'999'},plan[0]['fill'])
    def test_no_name_only_match(self):
        m=self.member();m['birth_date']=None
        self.assertEqual([],r.reconcile([m],self.source(PersonID='999'))[0])
    def test_existing_js_number_disambiguates_duplicate_dossiers(self):
        a=self.member(js_number='123');b=dict(self.member(),id=2)
        plan=r.reconcile([a,b],self.source(PersonID='999',**{'J+S-Nummer':'123'}))[0]
        self.assertEqual(1,plan[0]['member_id'])
    def test_conflicting_corroboration_does_not_choose_a_dossier(self):
        a=self.member(js_number='123');b=dict(self.member(),id=2,pass_number='456')
        self.assertEqual([],r.reconcile([a,b],self.source(PersonID='999',Passnummer='456',**{'J+S-Nummer':'123'}))[0])
    def test_missing_birth_date_requires_corroboration(self):
        m=self.member(email='same@example.test');m['birth_date']=None
        p=r.reconcile([m],self.source(PersonID='999',**{'E-Mail Privat':'same@example.test'}))[0]
        self.assertEqual('2000-01-02',p[0]['fill']['birth_date'])
    def test_identifier_owned_elsewhere(self):
        other=dict(self.member(),id=2,first_name='Other',pass_number='123')
        self.assertEqual([],r.reconcile([self.member(),other],self.source(Passnummer='123'))[0])
    def test_ahv_checks_checksum(self):
        prefix='756000000000';check=(-sum(int(n)*(1 if i%2==0 else 3) for i,n in enumerate(prefix)))%10
        self.assertEqual(prefix+str(check),r.ahv(prefix+str(check)))
        self.assertIsNone(r.ahv(prefix+str((check+1)%10)))
    def test_nationality_requires_unique_existing_lookup(self):
        source=self.source(**{'Nationalität':'Synthetic country'})
        countries=[dict(id=10,name='Synthetic country',code='SC',iso3='SYN')]
        self.assertEqual({'nationality_id':10},r.reconcile([self.member()],source,countries)[0][0]['fill'])
        countries.append(dict(id=11,name='Synthetic country',code='SC2',iso3='SY2'))
        self.assertEqual([],r.reconcile([self.member()],source,countries)[0])
    def test_duplicate_source_identity_does_not_apply_first(self):
        groups=self.source(PersonID='999');groups[('synthetic','fixture','2000-01-03')]=[('directory',3,{'PersonID':'998','E-Mail Privat':'same@example.test'})]
        m=self.member(email='same@example.test');m['birth_date']=None
        # First source also needs corroboration.
        groups[('synthetic','fixture','2000-01-02')][0][2]['E-Mail Privat']='same@example.test'
        self.assertEqual([],r.reconcile([m],groups)[0])

if __name__=='__main__':unittest.main()

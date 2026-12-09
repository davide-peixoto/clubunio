import importlib.util,pathlib,unittest
spec=importlib.util.spec_from_file_location('plan',pathlib.Path(__file__).parents[2]/'tools/association-authorised-plan.py');module=importlib.util.module_from_spec(spec);spec.loader.exec_module(module)

class AuthorisedPlanTest(unittest.TestCase):
    def member(self,**kw):
        m={'id':1,'first_name':'Anna','last_name':'Fixture','birth_date':'2000-01-01','row_version':'a'*64,'email':'fixture@example.test'};m.update(kw);return m
    def rows(self,**kw):
        r={'Vorname':'Anna Maria','Name':'Fixture','Geburtsdatum':'02.01.2000','E-Mail Privat':'fixture@example.test','PersonID':'123'};r.update(kw);return {('anna maria','fixture','2000-01-02'):[('directory',2,r)]}
    def plan(self,members,rows=None):return module.build({'members':members,'countries':[]},rows or self.rows(),{'a':'a'*64,'b':'b'*64})
    def test_authorised_birthdate_replacement_requires_independent_contact(self):
        p,_,_,_=self.plan([self.member()]);self.assertEqual({'birth_date':'2000-01-02'},p['plan'][0]['replace']);self.assertNotIn('email',p['plan'][0]['fill'])
    def test_name_without_contact_does_not_justify_overwriting_different_dob(self):
        p,_,_,_=self.plan([self.member(email=None)]);self.assertEqual([],p['plan'])
    def test_identifier_is_independent_evidence_for_correcting_dob(self):
        p,_,_,_=self.plan([self.member(email=None,sfv_person_id='123')]);self.assertEqual({'birth_date':'2000-01-02'},p['plan'][0]['replace'])
    def test_invalid_nonblank_placeholder_is_an_authorised_replacement(self):
        p,_,_,_=self.plan([self.member(birth_date='1899-12-30')]);item=p['plan'][0]
        self.assertEqual({'birth_date':'2000-01-02'},item['replace']);self.assertNotIn('birth_date',item['fill']);self.assertIn('federation_birth_date_authorised',item['evidence'])
    def test_email_only_fills_empty_field(self):
        p,_,_,_=self.plan([self.member(email=None,birth_date='2000-01-02')]);self.assertEqual('fixture@example.test',p['plan'][0]['fill']['email'])
    def test_existing_email_is_never_replaced(self):
        p,_,_,_=self.plan([self.member(email='kept@example.test',birth_date='2000-01-02')]);self.assertNotIn('email',p['plan'][0]['fill'])
    def test_shared_own_contact_and_equal_names_do_not_choose_between_dossiers(self):
        a=self.member();b=self.member(id=2);p,reviews,_,_=self.plan([a,b]);self.assertEqual([],p['plan']);self.assertEqual('duplicate_dossiers',reviews[0]['classification'])
    def test_existing_address_components_are_preserved(self):
        p,_,_,_=self.plan([self.member(birth_date='2000-01-02',street='Kept street',house_number='5',city='Kept city')],self.rows(Strasse='Other street 4',Ort='Other city',PLZ='1234'))
        self.assertTrue(all(f not in p['plan'][0]['fill']for f in ['street','postal_code','city']))
    def test_conflicting_source_dates_do_not_write_any_field(self):
        rows=self.rows();rows[('anna','fixture','2000-01-03')]=[('players',3,{'Vorname':'Anna','Name':'Fixture','Geburtsdatum':'03.01.2000','E-Mail Privat':'fixture@example.test','PersonID':'123'})]
        p,reviews,_,_=self.plan([self.member()],rows);self.assertEqual([],p['plan']);self.assertEqual('conflicting_federation_birth_dates',reviews[0]['classification'])

if __name__=='__main__':unittest.main()

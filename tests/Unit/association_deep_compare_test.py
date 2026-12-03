import importlib.util,pathlib,unittest
spec=importlib.util.spec_from_file_location('deep',pathlib.Path(__file__).parents[2]/'tools/association-deep-compare.py')
deep=importlib.util.module_from_spec(spec);spec.loader.exec_module(deep)

class DeepCompareTest(unittest.TestCase):
    def member(self,**kw):
        m={'id':1,'first_name':'Anna','last_name':'Müller','birth_date':'2000-01-02'};m.update(kw);return m
    def rows(self,**kw):
        r={'Vorname':'Anna Maria','Name':'Muller','Geburtsdatum':'02.01.2000'};r.update(kw);return [('players',2,r)]
    def test_compound_name_and_exact_dob(self):
        result=deep.compare_group(self.rows(),[self.member()]);self.assertEqual('unique_supported_match',result['classification']);self.assertIn('compound_given_name',result['evidence'])
    def test_hyphenated_given_names(self):
        self.assertEqual('unique_supported_match',deep.compare_group(self.rows(Vorname='Anna-Maria'),[self.member()])['classification'])
    def test_substrings_do_not_count_as_full_given_name_tokens(self):
        self.assertIsNone(deep.given_relation('Ann Maria','Anna'))
    def test_conflicting_dob_does_not_become_strong_from_contact(self):
        m=self.member(birth_date='2000-01-03',email='fixture@example.test')
        result=deep.compare_group(self.rows(**{'E-Mail Privat':'fixture@example.test'}),[m]);self.assertEqual('review_suggestion',result['classification'])
    def test_shared_dob_and_surname_of_twins_does_not_guess(self):
        a=self.member(first_name='Anna');b=self.member(id=2,first_name='Maria')
        self.assertEqual('duplicate_dossiers',deep.compare_group(self.rows(),[a,b])['classification'])
    def test_existing_identifier_can_disambiguate_duplicate_dossier(self):
        a=self.member(pass_number='123');b=self.member(id=2)
        self.assertEqual(1,deep.compare_group(self.rows(Passnummer='123'),[a,b])['member_id'])
    def test_conflicting_identifier_blocks_supported_match(self):
        self.assertNotEqual('unique_supported_match',deep.compare_group(self.rows(Passnummer='123'),[self.member(pass_number='456')])['classification'])
    def test_name_without_dob_is_suggestion_only(self):
        self.assertEqual('review_suggestion',deep.compare_group(self.rows(),[self.member(birth_date=None)])['classification'])
    def test_contact_corroborates_missing_dob(self):
        result=deep.compare_group(self.rows(**{'E-Mail Privat':'fixture@example.test'}),[self.member(birth_date=None,email='fixture@example.test')]);self.assertEqual('unique_supported_match',result['classification'])
    def test_normalizes_swiss_phone_format(self):
        self.assertEqual(deep.phone('079 000 00 00'),deep.phone('+41 79 000 00 00'))
    def test_surname_mismatch_not_accepted_from_first_name(self):
        self.assertNotEqual('unique_supported_match',deep.compare_group(self.rows(),[self.member(last_name='Other')])['classification'])
    def test_cross_source_dob_conflict_is_preserved(self):
        rows=self.rows()+self.rows(Geburtsdatum='03.01.2000')
        self.assertIn('birth_date',deep.source_conflicts(rows))

if __name__=='__main__':unittest.main()

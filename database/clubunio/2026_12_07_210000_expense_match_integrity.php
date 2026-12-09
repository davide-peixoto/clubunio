<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    protected $connection = 'clubunio';

    public function up(): void
    {
        $db = DB::connection('clubunio');
        if (! App\ClubUnio\Services\StageMigrationTarget::allows($db)) {
            throw new LogicException('Reviewed ClubUnio target required');
        }
        $db->unprepared($this->sql());
    }

    public function sql(): string
    {
        return <<<'SQL'
ALTER TABLE clubora.expense_types ADD COLUMN match_category varchar(16) CHECK (match_category IN ('referee','laundry'));
ALTER TABLE clubora.mobile_expense_receipts ADD COLUMN source_kind varchar(16) CHECK(source_kind IN ('text','html','eml','file')), ADD COLUMN source_sha256 char(64) CHECK(source_sha256 ~ '^[a-f0-9]{64}$'), ADD CONSTRAINT expense_receipt_source_pair CHECK ((source_kind IS NULL) = (source_sha256 IS NULL));
UPDATE clubora.expense_types SET match_category='laundry' WHERE amount_source='team_laundry';
UPDATE clubora.expense_types t SET match_category='referee' FROM clubora.tenants n WHERE n.id=t.tenant_id AND n.slug IN ('sv-sissach','sv-sissach-refresh') AND t.legacy_id=1;
ALTER TABLE clubora.expense_lines
 ADD COLUMN sfv_match_id bigint,
 ADD COLUMN match_category varchar(16) CHECK (match_category IN ('referee','laundry')),
 ADD COLUMN match_exception_kind varchar(16) CHECK (match_exception_kind IN ('tournament','other')),
 ADD COLUMN match_exception_label varchar(255),
 ADD COLUMN match_exception_reason varchar(1000),
 ADD CONSTRAINT expense_match_exclusive CHECK (sfv_match_id IS NULL OR match_exception_kind IS NULL),
 ADD CONSTRAINT expense_match_source FOREIGN KEY (tenant_id,sfv_match_id) REFERENCES clubora.sfv_schedule(tenant_id,match_id);
CREATE TABLE clubora.expense_match_claims (
 tenant_id bigint NOT NULL, sfv_match_id bigint NOT NULL, category varchar(16) NOT NULL CHECK(category IN ('referee','laundry')),
 expense_line_id bigint NOT NULL,
 PRIMARY KEY(tenant_id,sfv_match_id,category), UNIQUE(tenant_id,expense_line_id),
 FOREIGN KEY(tenant_id,expense_line_id) REFERENCES clubora.expense_lines(tenant_id,id),
 FOREIGN KEY(tenant_id,sfv_match_id) REFERENCES clubora.sfv_schedule(tenant_id,match_id)
);
REVOKE ALL ON clubora.expense_match_claims FROM PUBLIC;
CREATE FUNCTION clubora.refresh_expense_match_claims() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE target bigint;
BEGIN
 IF TG_TABLE_NAME='expenses' THEN
  target := NEW.id;
 ELSE
  target := NEW.expense_id;
 END IF;
 DELETE FROM clubora.expense_match_claims c USING clubora.expense_lines l WHERE c.tenant_id=NEW.tenant_id AND c.expense_line_id=l.id AND l.tenant_id=c.tenant_id AND l.expense_id=target;
 INSERT INTO clubora.expense_match_claims(tenant_id,sfv_match_id,category,expense_line_id)
 SELECT l.tenant_id,l.sfv_match_id,l.match_category,l.id FROM clubora.expense_lines l
 JOIN clubora.expenses e ON e.tenant_id=l.tenant_id AND e.id=l.expense_id
 JOIN clubora.expense_statuses s ON s.tenant_id=e.tenant_id AND s.id=e.status_id
 WHERE l.tenant_id=NEW.tenant_id AND l.expense_id=target AND l.active AND e.active AND s.code<>'R' AND l.sfv_match_id IS NOT NULL AND l.match_category IS NOT NULL;
 RETURN NEW;
END $$;
CREATE TRIGGER expense_line_match_claim AFTER INSERT OR UPDATE OF active,sfv_match_id,match_category,expense_id ON clubora.expense_lines FOR EACH ROW EXECUTE FUNCTION clubora.refresh_expense_match_claims();
CREATE TRIGGER expense_header_match_claim AFTER UPDATE OF active,status_id ON clubora.expenses FOR EACH ROW EXECUTE FUNCTION clubora.refresh_expense_match_claims();
CREATE FUNCTION clubora.refresh_expense_status_match_claims() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
 UPDATE clubora.expenses SET status_id=status_id WHERE tenant_id=NEW.tenant_id AND status_id=NEW.id;
 RETURN NEW;
END $$;
CREATE TRIGGER expense_status_match_claim AFTER UPDATE OF code ON clubora.expense_statuses FOR EACH ROW WHEN(OLD.code IS DISTINCT FROM NEW.code) EXECUTE FUNCTION clubora.refresh_expense_status_match_claims();
SQL;
    }

    public function down(): void
    {
        throw new LogicException('Retain expense match history; reviewed restore required');
    }
};

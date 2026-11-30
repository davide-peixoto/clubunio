<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    protected $connection = 'clubunio';

    public function up(): void
    {
        $db = DB::connection('clubunio');
        if ($db->getDriverName() !== 'pgsql' || !\App\ClubUnio\Services\StageMigrationTarget::allows($db)) {
            throw new LogicException('Reviewed ClubUnio PostgreSQL owner target required');
        }
        $db->unprepared($this->sql());
    }

    public function sql(): string
    {
        return <<<'SQL'
ALTER TABLE clubora.chat_conversations DROP CONSTRAINT chat_conversations_kind_check;
ALTER TABLE clubora.chat_conversations ADD CONSTRAINT chat_conversations_kind_check
 CHECK(kind IN ('team','staff','direct','announcements','event','system','group'));
ALTER TABLE clubora.chat_memberships ADD group_moderator boolean NOT NULL DEFAULT false;
ALTER TABLE clubora.chat_attachments ADD UNIQUE(tenant_id,id);
CREATE TABLE clubora.chat_groups (
 tenant_id bigint NOT NULL, conversation_id bigint NOT NULL,
 system_key varchar(40), name varchar(120), description varchar(1000), image_attachment_id uuid,
 created_by bigint REFERENCES clubora.accounts(id), revision integer NOT NULL DEFAULT 1 CHECK(revision > 0),
 archived_at timestamptz, created_at timestamptz NOT NULL DEFAULT now(),
 PRIMARY KEY(tenant_id,conversation_id), UNIQUE(tenant_id,system_key),
 FOREIGN KEY(tenant_id,conversation_id) REFERENCES clubora.chat_conversations(tenant_id,id),
 FOREIGN KEY(tenant_id,image_attachment_id) REFERENCES clubora.chat_attachments(tenant_id,id),
 CHECK((system_key IS NOT NULL AND system_key IN ('all_staff','sporting_leadership','board') AND name IS NULL AND created_by IS NULL)
    OR (system_key IS NULL AND name IS NOT NULL AND created_by IS NOT NULL))
);
CREATE TABLE clubora.chat_board_functions (
 tenant_id bigint NOT NULL, club_function_id bigint NOT NULL,
 PRIMARY KEY(tenant_id,club_function_id),
 FOREIGN KEY(tenant_id,club_function_id) REFERENCES clubora.club_functions(tenant_id,id)
);
CREATE TABLE clubora.chat_group_commands (
 tenant_id bigint NOT NULL, account_id bigint NOT NULL REFERENCES clubora.accounts(id), command_id uuid NOT NULL,
 conversation_id bigint NOT NULL, action varchar(30) NOT NULL, content_hash char(64) NOT NULL,
 payload_encrypted text NOT NULL, result_revision integer NOT NULL, created_at timestamptz NOT NULL DEFAULT now(),
 PRIMARY KEY(tenant_id,account_id,command_id),
 FOREIGN KEY(tenant_id,conversation_id) REFERENCES clubora.chat_conversations(tenant_id,id)
);
REVOKE ALL ON clubora.chat_groups, clubora.chat_board_functions, clubora.chat_group_commands FROM PUBLIC;
SQL;
    }

    public function down(): void { throw new LogicException('Retain group membership/audit data; reviewed restore required'); }
};

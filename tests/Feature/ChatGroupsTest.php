<?php

namespace Tests\Feature;

use App\ClubUnio\Mobile\{ChatAccess, ChatAttachments, ChatControls, ChatGroups, ChatGroupSystemSettings, ChatPushPublications, ChatService};
use App\ClubUnio\Models\{Account, Tenant};
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Crypt, DB, Http, Mail};
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

final class ChatGroupsTest extends TestCase
{
    private $db;
    private Account $actor;
    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'clubunio', 'database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'clubunio-chat-groups.enabled' => true, 'clubunio-chat-groups.tenant_ids' => [10], 'clubunio-mobile.module_releases_enabled' => false,
            'clubunio-mobile-push.enabled' => false, 'clubunio-verein-oidc.invites_enabled' => false]);
        DB::purge('clubunio');
        $this->db = DB::connection('clubunio');
        $this->db->statement("ATTACH DATABASE ':memory:' AS clubora");
        $this->db->unprepared(<<<'SQL'
CREATE TABLE clubora.accounts (id integer PRIMARY KEY, active boolean, api_only boolean, display_name text);
CREATE TABLE clubora.tenants (id integer PRIMARY KEY);
CREATE TABLE clubora.tenant_accounts (tenant_id integer, account_id integer, role text, access_profile_id integer, portal_enabled boolean DEFAULT 0);
CREATE TABLE clubora.account_roles (code text PRIMARY KEY, active boolean);
CREATE TABLE clubora.access_profiles (id integer PRIMARY KEY, tenant_id integer, active boolean, permissions text);
CREATE TABLE clubora.members (mother_email text, father_email text, id integer PRIMARY KEY, tenant_id integer, status_id integer, archived_at text, exit_date text, birth_date text default '2000-01-01');
CREATE TABLE clubora.member_statuses (id integer PRIMARY KEY, tenant_id integer, ends_membership boolean);
CREATE TABLE clubora.account_member_links (tenant_id integer, account_id integer, member_id integer, kind text, state text, source text default 'manual');
CREATE TABLE clubora.chat_conversations (id integer PRIMARY KEY AUTOINCREMENT, tenant_id integer, kind text, scope_key text, team_season_id integer, event_id integer, created_at text, UNIQUE(tenant_id,scope_key));
CREATE TABLE clubora.chat_groups (tenant_id integer, conversation_id integer, system_key text, name text, description text, image_attachment_id text, created_by integer, revision integer DEFAULT 1, archived_at text, PRIMARY KEY(tenant_id,conversation_id), UNIQUE(tenant_id,system_key));
CREATE TABLE clubora.chat_group_commands (tenant_id integer, account_id integer, command_id text, conversation_id integer, action text, content_hash text, payload_encrypted text, result_revision integer, PRIMARY KEY(tenant_id,account_id,command_id));
CREATE TABLE clubora.chat_memberships (tenant_id integer, conversation_id integer, account_id integer, joined_after integer DEFAULT 0, read_message_id integer DEFAULT 0, left_at text, muted boolean DEFAULT 0, group_moderator boolean DEFAULT 0, PRIMARY KEY(conversation_id,account_id));
CREATE TABLE clubora.chat_messages (id integer PRIMARY KEY AUTOINCREMENT, tenant_id integer, conversation_id integer, account_id integer, client_id text, content_hash text, kind text DEFAULT 'text', body_encrypted text, reply_to_message_id integer, object_id integer, revision integer DEFAULT 1, deleted_at text, created_at text);
CREATE TABLE clubora.chat_changes (id integer PRIMARY KEY AUTOINCREMENT, tenant_id integer, conversation_id integer, message_id integer, actor_id integer, action text, revision integer, created_at text);
CREATE TABLE clubora.chat_attachments (id text PRIMARY KEY, tenant_id integer, conversation_id integer, account_id integer, message_id integer, state text, mime_type text, bytes_encrypted text, sha256 text, created_at text, filename_encrypted text, client_id text, byte_count integer, scanner_version text, scanned_at text);
CREATE TABLE clubora.mobile_ai_work (tenant_id integer, message_id integer, result_encrypted text, state text);
CREATE TABLE clubora.chat_reactions (tenant_id integer, message_id integer, account_id integer, emoji text, updated_at text);
CREATE TABLE clubora.chat_polls (id integer PRIMARY KEY AUTOINCREMENT, tenant_id integer, conversation_id integer, question text, options text, multiple boolean, closes_at text);
CREATE TABLE clubora.chat_votes (tenant_id integer, poll_id integer, account_id integer, choices text, updated_at text);
CREATE TABLE clubora.chat_blocks (tenant_id integer, account_id integer, other_account_id integer);
CREATE TABLE clubora.chat_board_functions (tenant_id integer, club_function_id integer);
CREATE TABLE clubora.member_functions (tenant_id integer, member_id integer, club_function_id integer, active boolean);
CREATE TABLE clubora.club_functions (id integer PRIMARY KEY, tenant_id integer, active boolean, name text);
CREATE TABLE clubora.object_changes (id integer PRIMARY KEY AUTOINCREMENT, tenant_id integer, actor_id integer, object_type text, object_id integer, before_value text, after_value text);
CREATE TABLE clubora.teams (id integer PRIMARY KEY, tenant_id integer, active boolean, name text);
CREATE TABLE clubora.team_seasons (id integer PRIMARY KEY, tenant_id integer, season_id integer, team_id integer, active boolean);
CREATE TABLE clubora.seasons (id integer PRIMARY KEY, tenant_id integer, legacy_id integer, name text, active boolean, starts_on text, ends_on text);
CREATE TABLE clubora.team_staff (tenant_id integer, team_season_id integer, member_id integer, staff_function_id integer, active boolean);
CREATE TABLE clubora.staff_functions (tenant_id integer, id integer, active boolean);
CREATE TABLE clubora.technical_leads (tenant_id integer, team_season_id integer, member_id integer, active boolean);
CREATE TABLE clubora.tenant_settings (tenant_id integer, area text, key text, encrypted_value text);
INSERT INTO clubora.tenants VALUES (10), (20);
INSERT INTO clubora.accounts VALUES (1,1,0,'Creator'),(2,1,0,'Office'),(3,1,0,'Another office'),(4,1,0,'Uninvited admin'),(9,1,0,'Foreign secret');
INSERT INTO clubora.tenant_accounts (tenant_id,account_id,role,access_profile_id) VALUES (10,1,'profile',100),(10,2,'office',null),(10,3,'office',null),(10,4,'admin',null),(20,9,'office',null);
INSERT INTO clubora.account_roles VALUES ('profile',1);
INSERT INTO clubora.access_profiles VALUES (100,10,1,'["chat.view","chat.send","chat.create_group","chat.moderate","chat.poll","chat.download","chat.upload"]');
INSERT INTO clubora.members(id,tenant_id,status_id,archived_at,exit_date) VALUES (11,10,null,null,null);
INSERT INTO clubora.account_member_links(tenant_id,account_id,member_id,kind,state) VALUES (10,1,11,'self','approved');
INSERT INTO clubora.seasons VALUES (1,10,null,'Current',1,null,null),(2,10,null,'Next',1,null,null);
INSERT INTO clubora.teams VALUES (1,10,1,'Team');
INSERT INTO clubora.team_seasons VALUES (1,10,1,1,1),(2,10,2,1,1);
SQL);
        $this->actor = Account::findOrFail(1);
        $this->tenant = Tenant::findOrFail(10);
        $this->app->instance('request', Request::create('/chat-data/group-create', 'POST'));
        $this->db->table('clubora.tenant_settings')->insert(['tenant_id' => 10, 'area' => 'general', 'key' => 'SaisonID', 'encrypted_value' => Crypt::encryptString('1')]);
        Http::preventStrayRequests(); Mail::fake();
    }

    private function create(array $participants = [2]): int
    {
        return app(ChatGroups::class)->command($this->actor, $this->tenant, 'create', ['command_id' => (string) Str::uuid(), 'name' => 'Private group', 'participants' => $participants])['id'];
    }

    private function command(int $id, string $action, array $data = []): array
    {
        return app(ChatGroups::class)->command($this->actor, $this->tenant, $action, $data + ['command_id' => (string) Str::uuid(), 'revision' => (int) $this->db->table('clubora.chat_groups')->where('conversation_id', $id)->value('revision')], $id);
    }

    private function denies(int $status, callable $run): void
    {
        try { $run(); $this->fail('Expected denial'); }
        catch (HttpExceptionInterface $e) { $this->assertSame($status, $e->getStatusCode()); }
    }

    private function staged(int $chat, array $overrides = []): string
    {
        config(['clubunio-mobile.uploads_enabled' => true]);
        $id = $overrides['id'] ?? (string) Str::uuid();
        $bytes = 'Synthetic image '.$id;
        $this->db->table('clubora.chat_attachments')->insert($overrides + ['id' => $id,
            'tenant_id' => 10, 'conversation_id' => $chat, 'account_id' => 1, 'state' => 'clean',
            'mime_type' => 'image/png', 'bytes_encrypted' => Crypt::encryptString($bytes),
            'sha256' => hash('sha256', $bytes), 'byte_count' => strlen($bytes),
            'filename_encrypted' => Crypt::encryptString('image.png'), 'client_id' => (string) Str::uuid(),
            'created_at' => now()->subDays(3)->toIso8601String()]);
        return $id;
    }

    private function attachment(string $id): object
    {
        return $this->db->table('clubora.chat_attachments')->where('id', $id)->firstOrFail();
    }

    private function boardFunctions(): void
    {
        $this->db->table('clubora.club_functions')->insert([
            ['id' => 5, 'tenant_id' => 10, 'active' => true, 'name' => 'Chair'],
            ['id' => 6, 'tenant_id' => 10, 'active' => true, 'name' => 'Treasury'],
            ['id' => 7, 'tenant_id' => 10, 'active' => false, 'name' => 'Inactive function'],
            ['id' => 9, 'tenant_id' => 20, 'active' => true, 'name' => 'Foreign function'],
        ]);
    }

    public function test_opt_in_and_creation_right_are_separate_from_all_team_visibility(): void
    {
        $this->assertTrue(app(ChatAccess::class)->allows($this->actor, $this->tenant, 'create_group'));
        $this->assertFalse(app(ChatAccess::class)->allows($this->actor, $this->tenant, 'groups'));
        $this->assertFalse(app(ChatGroups::class)->available(Tenant::findOrFail(20)));
        $this->db->table('clubora.access_profiles')->update(['permissions' => '["chat.view","chat.send","chat.groups"]']);
        $this->denies(403, fn () => $this->create());
        config(['clubunio-chat-groups.enabled' => false]);
        $this->denies(503, fn () => $this->create());
        $this->assertSame([], app(ChatGroups::class)->provision($this->actor, $this->tenant));
    }

    public function test_creation_is_idempotent_and_admins_do_not_inherit_private_read_or_moderation(): void
    {
        $data = ['command_id' => (string) Str::uuid(), 'name' => 'Exact user title', 'participants' => [2]];
        $s = app(ChatGroups::class);
        $first = $s->command($this->actor, $this->tenant, 'create', $data);
        $retry = $s->command($this->actor, $this->tenant, 'create', $data);
        $this->assertTrue($retry['replayed']);
        $this->assertSame($first['id'], $retry['id']);
        $this->assertSame(1, $this->db->table('clubora.chat_groups')->count());
        $this->denies(409, fn () => $s->command($this->actor, $this->tenant, 'create', array_replace($data, ['name' => 'Changed'])));
        $chat = app(ChatService::class)->chat($this->actor, $this->tenant, $first['id']);
        $this->assertTrue($s->moderator($this->actor, $this->tenant, $chat));
        $this->assertFalse($s->moderator(Account::findOrFail(2), $this->tenant, $chat));
        $this->denies(404, fn () => app(ChatService::class)->chat(Account::findOrFail(4), $this->tenant, $chat->id));
        $this->assertSame($data, json_decode(Crypt::decryptString($this->db->table('clubora.chat_group_commands')->value('payload_encrypted')), true));
    }

    public function test_invalid_or_foreign_or_blocked_contacts_are_atomic_and_never_return_names(): void
    {
        $this->denies(404, fn () => $this->create([2, 9]));
        $this->assertSame(0, $this->db->table('clubora.chat_groups')->count());
        $this->db->table('clubora.chat_blocks')->insert(['tenant_id' => 10, 'account_id' => 3, 'other_account_id' => 1]);
        $this->denies(404, fn () => $this->create([3]));
        $people = app(ChatGroups::class)->contacts($this->actor, $this->tenant);
        $this->assertSame([2, 4], array_column($people, 'id'));
        $this->assertStringNotContainsString('Foreign secret', json_encode($people));
    }

    public function test_join_boundary_removed_access_rejoin_and_existing_message_features(): void
    {
        $id = $this->create(); $s = app(ChatService::class);
        $old = $s->send($this->actor, $this->tenant, $id, ['client_id' => (string) Str::uuid(), 'text' => 'Before join']);
        $this->command($id, 'add', ['participants' => [3]]);
        $new = $s->send($this->actor, $this->tenant, $id, ['client_id' => (string) Str::uuid(), 'text' => 'Visible', 'reply_to_message_id' => $old->id]);
        $third = Account::findOrFail(3);
        $page = $s->messages($third, $this->tenant, $id);
        $this->assertSame([$new->id], array_column($page['data'], 'id'));
        $this->assertTrue($page['data'][0]['reply']['deleted']);
        $this->denies(404, fn () => app(ChatControls::class)->visible($third, $this->tenant, $old->id));
        $this->command($id, 'remove', ['account_id' => 3]);
        $this->denies(404, fn () => $s->messages($third, $this->tenant, $id));
        $this->denies(404, fn () => $s->send($third, $this->tenant, $id, ['client_id' => (string) Str::uuid(), 'text' => 'No']));
        $this->command($id, 'add', ['participants' => [3]]);
        $this->assertSame([], $s->messages($third, $this->tenant, $id)['data']);
    }

    public function test_revision_moderator_transfer_last_moderator_and_archiving(): void
    {
        $id = $this->create();
        $this->denies(409, fn () => $this->command($id, 'leave'));
        $this->command($id, 'moderator', ['account_id' => 2, 'moderator' => true]);
        $this->db->table('clubora.accounts')->where('id', 2)->update(['active' => false]);
        $this->denies(409, fn () => $this->command($id, 'leave'));
        $this->db->table('clubora.accounts')->where('id', 2)->update(['active' => true]);
        $this->denies(409, fn () => $this->command($id, 'update', ['revision' => 1, 'name' => 'Stale']));
        $this->command($id, 'update', ['name' => 'New name', 'description' => 'Untouched free text']);
        $this->assertSame('Untouched free text', app(ChatGroups::class)->details($this->actor, $this->tenant, $id)['description']);
        $this->command($id, 'archive');
        $this->denies(409, fn () => app(ChatService::class)->send($this->actor, $this->tenant, $id, ['client_id' => (string) Str::uuid(), 'text' => 'Archived']));
        $this->assertSame([], app(ChatService::class)->messages($this->actor, $this->tenant, $id)['data']);
        $leave = ['command_id' => (string) Str::uuid()];
        $revision = (int) $this->db->table('clubora.chat_groups')->value('revision');
        $result = $this->command($id, 'leave', $leave + ['revision' => $revision]);
        $this->assertTrue(app(ChatGroups::class)->command($this->actor, $this->tenant, 'leave', $leave + ['revision' => $revision], $id)['replayed']);
        $this->denies(404, fn () => app(ChatService::class)->messages($this->actor, $this->tenant, $id));
        $this->assertGreaterThan($revision, $result['revision']);
    }

    public function test_systems_follow_actual_staff_season_and_explicit_board_assignments_not_roles_or_parents(): void
    {
        $g = app(ChatGroups::class);
        $this->assertFalse($g->systemAllowed($this->actor, $this->tenant, 'all_staff'));
        $this->db->table('clubora.team_staff')->insert(['tenant_id' => 10, 'team_season_id' => 1, 'member_id' => 11, 'active' => true]);
        $this->assertTrue($g->systemAllowed($this->actor, $this->tenant, 'all_staff'));
        $this->db->table('clubora.staff_functions')->insert(['tenant_id' => 10, 'id' => 8, 'active' => false]);
        $this->db->table('clubora.team_staff')->update(['staff_function_id' => 8]);
        $this->assertFalse($g->systemAllowed($this->actor, $this->tenant, 'all_staff'));
        $this->db->table('clubora.team_staff')->update(['staff_function_id' => null]);
        $this->assertFalse($g->systemAllowed($this->actor, $this->tenant, 'sporting_leadership'));
        $this->db->table('clubora.technical_leads')->insert(['tenant_id' => 10, 'team_season_id' => 1, 'member_id' => 11, 'active' => true]);
        $this->assertTrue($g->systemAllowed($this->actor, $this->tenant, 'sporting_leadership'));
        $this->db->table('clubora.tenant_settings')->update(['encrypted_value' => Crypt::encryptString('2')]);
        $this->assertFalse($g->systemAllowed($this->actor, $this->tenant, 'all_staff'));
        $admin = Account::findOrFail(4);
        $this->assertTrue($g->systemAllowed($admin, $this->tenant, 'sporting_leadership'));
        $this->assertFalse($g->systemAllowed($admin, $this->tenant, 'board'));
        $this->db->table('clubora.club_functions')->insert(['id' => 5, 'tenant_id' => 10, 'active' => true]);
        $this->db->table('clubora.chat_board_functions')->insert(['tenant_id' => 10, 'club_function_id' => 5]);
        $this->db->table('clubora.member_functions')->insert(['tenant_id' => 10, 'member_id' => 11, 'club_function_id' => 5, 'active' => true]);
        $this->assertTrue($g->systemAllowed($this->actor, $this->tenant, 'board'));
        $this->db->table('clubora.account_member_links')->update(['kind' => 'parent']);
        $this->assertFalse($g->systemAllowed($this->actor, $this->tenant, 'board'));
    }

    public function test_push_source_rechecks_removed_members_season_and_archiving_without_external_send(): void
    {
        $id = $this->create();
        $message = app(ChatService::class)->send($this->actor, $this->tenant, $id, ['client_id' => (string) Str::uuid(), 'text' => 'Current']);
        $this->assertNotNull(app(ChatPushPublications::class)->source($this->tenant, $message->id));
        $this->command($id, 'add', ['participants' => [3]]);
        $this->assertNull(app(ChatPushPublications::class)->source($this->tenant, $message->id, 3));
        $this->assertNotNull(app(ChatPushPublications::class)->source($this->tenant, $message->id, 2));
        $this->command($id, 'remove', ['account_id' => 2]);
        $this->assertNull(app(ChatPushPublications::class)->source($this->tenant, $message->id, 2));
        $this->command($id, 'archive');
        $this->assertNull(app(ChatPushPublications::class)->source($this->tenant, $message->id));
        $this->db->table('clubora.team_staff')->insert(['tenant_id' => 10, 'team_season_id' => 1, 'member_id' => 11, 'active' => true]);
        $ids = app(ChatGroups::class)->provision($this->actor, $this->tenant);
        $system = $ids[0];
        $message = app(ChatService::class)->send($this->actor, $this->tenant, $system, ['client_id' => (string) Str::uuid(), 'text' => 'Staff']);
        $this->assertNotNull(app(ChatPushPublications::class)->source($this->tenant, $message->id));
        $this->db->table('clubora.team_staff')->update(['active' => false]);
        $this->assertNull(app(ChatPushPublications::class)->source($this->tenant, $message->id));
        $this->denies(404, fn () => app(ChatService::class)->messages($this->actor, $this->tenant, $system));
        Http::assertNothingSent(); Mail::assertNothingSent();
    }

    public function test_owner_sql_can_be_compiled_without_bootstrap_or_database_access(): void
    {
        $migration = require base_path('database/clubunio/2026_11_30_020020_club_chat_groups.php');
        $this->db->enableQueryLog(); $this->db->flushQueryLog();
        $sql = $migration->sql();
        $this->assertSame([], $this->db->getQueryLog());
        $this->assertStringContainsString('CREATE TABLE clubora.chat_groups', $sql);
        $this->assertStringContainsString('FOREIGN KEY(tenant_id,conversation_id)', $sql);
        $this->assertStringNotContainsString('INSERT INTO', $sql);
    }

    public function test_existing_poll_vote_reactions_and_delta_share_group_authorization(): void
    {
        $id = $this->create(); $s = app(ChatService::class);
        $message = $s->send($this->actor, $this->tenant, $id, ['client_id' => (string) Str::uuid(), 'kind' => 'poll', 'text' => 'Question',
            'poll' => ['options' => ['One', 'Two'], 'multiple' => false, 'closes_at' => now()->addDay()->toIso8601String()]]);
        $office = Account::findOrFail(2);
        $poll = $s->pollDto($office, $this->tenant, $message->object_id);
        $this->assertSame(1, $s->vote($office, $this->tenant, $message->object_id, [$poll['options'][0]['id']])['voters']);
        $controls = app(ChatControls::class);
        $controls->react($office, $this->tenant, $message->id, 1, "\u{1F44D}");
        $changes = $controls->changes($office, $this->tenant, $id, 0);
        $this->assertNotEmpty($changes['data']);
        $this->assertSame(1, $s->messageDto($office, $this->tenant, $message)['reactions'][0]['count']);
        $this->command($id, 'remove', ['account_id' => 2]);
        $this->denies(404, fn () => $s->vote($office, $this->tenant, $message->object_id, []));
        $this->denies(404, fn () => $controls->changes($office, $this->tenant, $id, 0));
        $this->denies(404, fn () => $controls->react($office, $this->tenant, $message->id, 1, null));
    }

    public function test_group_image_requires_clean_owned_same_conversation_attachment_and_current_read(): void
    {
        config(['clubunio-mobile.uploads_enabled' => true]);
        $id = $this->create(); $uuid = (string) Str::uuid();
        $this->db->table('clubora.chat_attachments')->insert(['id' => $uuid, 'tenant_id' => 10, 'conversation_id' => $id,
            'account_id' => 1, 'state' => 'quarantine', 'mime_type' => 'image/png', 'bytes_encrypted' => Crypt::encryptString('Synthetic scanned image'),
            'sha256' => hash('sha256', 'Synthetic scanned image')]);
        $this->denies(409, fn () => $this->command($id, 'update', ['image_attachment_id' => $uuid]));
        $this->db->table('clubora.chat_attachments')->update(['state' => 'clean']);
        $this->command($id, 'update', ['image_attachment_id' => $uuid]);
        $image = app(ChatGroups::class)->image($this->actor, $this->tenant, $id, true)->getData(true);
        $this->assertSame('Synthetic scanned image', base64_decode($image['data']['bytes_base64'], true));
        $this->db->table('clubora.chat_attachments')->update(['tenant_id' => 20]);
        try { app(ChatGroups::class)->image($this->actor, $this->tenant, $id); $this->fail('Foreign image'); }
        catch (\Illuminate\Database\RecordNotFoundException $e) { $this->assertTrue(true); }
    }

    public function test_active_picture_cannot_be_cancelled_even_by_its_uploader_after_demotion(): void
    {
        $id = $this->create(); $image = $this->staged($id);
        $this->command($id, 'update', ['image_attachment_id' => $image]);
        $before = $this->attachment($image)->bytes_encrypted;
        $s = app(ChatAttachments::class);
        $this->denies(409, fn () => $s->removeStaged($this->actor, $this->tenant, $image));
        $this->command($id, 'moderator', ['account_id' => 2, 'moderator' => true]);
        $this->command($id, 'moderator', ['account_id' => 1, 'moderator' => false]);
        $this->denies(409, fn () => $s->removeStaged($this->actor, $this->tenant, $image));
        // Exercise the real web dispatch adapter as well as the common service.
        $dispatch = new \ReflectionMethod(\App\ClubUnio\Http\WebChatController::class, 'dispatch');
        $this->denies(409, fn () => $dispatch->invoke(app(\App\ClubUnio\Http\WebChatController::class),
            Request::create('/chat-data/attachment-remove', 'POST', ['attachment_id' => $image]),
            $this->actor, $this->tenant, 'attachment-remove', null));
        $this->assertSame($before, $this->attachment($image)->bytes_encrypted);
        $this->assertSame('clean', $this->attachment($image)->state);
        $this->command($id, 'leave');
        $this->denies(404, fn () => $s->removeStaged($this->actor, $this->tenant, $image));
        $this->assertSame($before, $this->attachment($image)->bytes_encrypted);
    }

    public function test_picture_and_message_bindings_are_exclusive_in_both_directions(): void
    {
        $id = $this->create(); $image = $this->staged($id);
        $this->command($id, 'update', ['image_attachment_id' => $image]);
        $this->denies(409, fn () => app(ChatService::class)->send($this->actor, $this->tenant, $id,
            ['client_id' => (string) Str::uuid(), 'text' => 'Double binding', 'attachment_id' => $image]));
        $this->assertSame(0, $this->db->table('clubora.chat_messages')->count());
        $this->assertNull($this->attachment($image)->message_id);
        $file = $this->staged($id);
        $message = app(ChatService::class)->send($this->actor, $this->tenant, $id,
            ['client_id' => (string) Str::uuid(), 'text' => 'Normal attachment', 'attachment_id' => $file]);
        $this->denies(409, fn () => $this->command($id, 'update', ['image_attachment_id' => $file]));
        $this->assertSame($message->id, $this->attachment($file)->message_id);
        $this->assertSame($image, app(ChatGroups::class)->details($this->actor, $this->tenant, $id)['image_attachment_id']);
    }

    public function test_picture_replace_and_clear_retire_bytes_atomically_without_replay_resurrection(): void
    {
        $id = $this->create(); $first = $this->staged($id); $second = $this->staged($id);
        $this->command($id, 'update', ['image_attachment_id' => $first]);
        $replace = ['command_id' => (string) Str::uuid(), 'revision' => 2, 'image_attachment_id' => $second];
        $this->command($id, 'update', $replace);
        $this->assertNull($this->attachment($first)->bytes_encrypted);
        $this->assertSame('removed', $this->attachment($first)->state);
        $this->assertNotNull($this->attachment($second)->bytes_encrypted);
        // An unchanged reference must not retire its own current image.
        $this->command($id, 'update', ['image_attachment_id' => $second]);
        $this->assertNotNull($this->attachment($second)->bytes_encrypted);
        $this->assertTrue($this->command($id, 'update', $replace)['replayed']);
        $this->assertSame($second, app(ChatGroups::class)->details($this->actor, $this->tenant, $id)['image_attachment_id']);
        $this->command($id, 'moderator', ['account_id' => 2, 'moderator' => true]);
        $this->command($id, 'leave');
        $revision = (int) $this->db->table('clubora.chat_groups')->where('conversation_id', $id)->value('revision');
        $clear = ['command_id' => (string) Str::uuid(), 'revision' => $revision, 'image_attachment_id' => null];
        $g = app(ChatGroups::class); $office = Account::findOrFail(2);
        $g->command($office, $this->tenant, 'update', $clear, $id);
        $this->assertNull($this->attachment($second)->bytes_encrypted);
        $this->assertSame('removed', $this->attachment($second)->state);
        $this->assertTrue($g->command($office, $this->tenant, 'update', $clear, $id)['replayed']);
        $this->assertNull($g->details($office, $this->tenant, $id)['image_attachment_id']);
        $this->denies(409, fn () => $g->command($office, $this->tenant, 'update',
            ['command_id' => (string) Str::uuid(), 'revision' => $revision, 'image_attachment_id' => $first], $id));
    }

    public function test_image_release_and_reference_roll_back_together_on_audit_failure(): void
    {
        $id = $this->create(); $first = $this->staged($id); $second = $this->staged($id);
        $this->command($id, 'update', ['image_attachment_id' => $first]);
        $this->db->unprepared("CREATE TRIGGER clubora.reject_group_audit BEFORE INSERT ON chat_group_commands BEGIN SELECT RAISE(ABORT, 'synthetic audit failure'); END");
        try { $this->command($id, 'update', ['image_attachment_id' => $second]); $this->fail('Expected rollback'); }
        catch (\Illuminate\Database\QueryException $e) { $this->assertStringContainsString('synthetic audit failure', $e->getMessage()); }
        $this->assertSame($first, app(ChatGroups::class)->details($this->actor, $this->tenant, $id)['image_attachment_id']);
        $this->assertNotNull($this->attachment($first)->bytes_encrypted);
        $this->assertNotNull($this->attachment($second)->bytes_encrypted);
        $this->assertSame(2, (int) $this->db->table('clubora.chat_groups')->where('conversation_id', $id)->value('revision'));
    }

    public function test_cleanup_preserves_referenced_archived_disabled_recent_message_and_foreign_bytes(): void
    {
        $id = $this->create(); $image = $this->staged($id); $orphan = $this->staged($id);
        $recent = $this->staged($id, ['created_at' => now()->toIso8601String()]);
        $foreign = $this->staged($id, ['tenant_id' => 20]);
        $bound = $this->staged($id, ['message_id' => 77]);
        $this->command($id, 'update', ['image_attachment_id' => $image]);
        $this->command($id, 'archive');
        config(['clubunio-chat-groups.enabled' => false, 'clubunio-chat-groups.tenant_ids' => []]);
        $s = app(ChatAttachments::class);
        $this->assertSame(1, $s->cleanupStaged($this->tenant));
        $this->assertNull($this->attachment($orphan)->bytes_encrypted);
        $this->assertSame('removed', $this->attachment($orphan)->state);
        foreach ([$image, $recent, $foreign, $bound] as $kept) $this->assertNotNull($this->attachment($kept)->bytes_encrypted);
        $this->assertSame(0, $s->cleanupStaged($this->tenant));
        $this->assertSame(5, $this->db->table('clubora.chat_attachments')->count());
    }

    public function test_cleanup_is_bounded_keeps_uuid_tombstones_and_does_not_rehydrate_on_upload_retry(): void
    {
        $id = $this->create(); $pdf = "%PDF-1.4\nSynthetic orphan\n%%EOF"; $client = (string) Str::uuid();
        $attachment = $this->staged($id, ['mime_type' => 'application/pdf', 'client_id' => $client,
            'sha256' => hash('sha256', $pdf), 'bytes_encrypted' => Crypt::encryptString($pdf)]);
        $other = $this->staged($id, ['state' => 'quarantine']);
        $s = app(ChatAttachments::class);
        $this->assertSame(1, $s->cleanupStaged($this->tenant, limit: 1));
        $this->assertSame(1, $s->cleanupStaged($this->tenant, limit: 1));
        $this->assertSame(0, $s->cleanupStaged($this->tenant, limit: 1));
        $this->assertNull($this->attachment($attachment)->bytes_encrypted);
        $this->assertNull($this->attachment($other)->bytes_encrypted);
        $this->assertSame(hash('sha256', $pdf), $this->attachment($attachment)->sha256);
        $retry = $s->stage($this->actor, $this->tenant, $id, $client, UploadedFile::fake()->createWithContent('orphan.pdf', $pdf));
        $this->assertSame(['id' => $attachment, 'state' => 'removed'], $retry);
        $this->assertNull($this->attachment($attachment)->bytes_encrypted);
        $this->assertSame(2, $this->db->table('clubora.chat_attachments')->count());
    }

    public function test_direct_cancellation_of_unused_upload_is_idempotent_and_tenant_scoped(): void
    {
        $id = $this->create(); $unused = $this->staged($id);
        $s = app(ChatAttachments::class);
        try { $s->removeStaged($this->actor, Tenant::findOrFail(20), $unused); $this->fail('Foreign attachment'); }
        catch (\Illuminate\Database\Eloquent\ModelNotFoundException|\Illuminate\Database\RecordNotFoundException|HttpExceptionInterface $e) {
            if ($e instanceof HttpExceptionInterface) $this->assertContains($e->getStatusCode(), [403, 404]);
            else $this->assertTrue(true);
        }
        $this->assertNotNull($this->attachment($unused)->bytes_encrypted);
        $this->assertSame(['removed' => true], $s->removeStaged($this->actor, $this->tenant, $unused));
        $this->assertSame(['removed' => true], $s->removeStaged($this->actor, $this->tenant, $unused));
        $this->assertNull($this->attachment($unused)->bytes_encrypted);
    }

    public function test_message_delete_cannot_erase_a_legacy_picture_reference_and_detach_releases_it(): void
    {
        $id = $this->create(); $image = $this->staged($id);
        $this->command($id, 'update', ['image_attachment_id' => $image]);
        $message = app(ChatService::class)->send($this->actor, $this->tenant, $id, ['client_id' => (string) Str::uuid(), 'text' => 'Legacy dual-bound message']);
        $this->db->table('clubora.chat_attachments')->where('id', $image)->update(['message_id' => $message->id]);
        $deleted = app(ChatControls::class)->edit($this->actor, $this->tenant, $message->id, 1, null);
        $this->assertNotNull($deleted->deleted_at);
        $this->assertNotNull($this->attachment($image)->bytes_encrypted);
        $this->assertSame('clean', $this->attachment($image)->state);
        $this->command($id, 'update', ['image_attachment_id' => null]);
        $this->assertNull($this->attachment($image)->bytes_encrypted);
    }

    public function test_detaching_a_legacy_dual_binding_preserves_the_live_message_until_its_deletion(): void
    {
        $id = $this->create(); $image = $this->staged($id);
        $this->command($id, 'update', ['image_attachment_id' => $image]);
        $message = app(ChatService::class)->send($this->actor, $this->tenant, $id, ['client_id' => (string) Str::uuid(), 'text' => 'Live attachment']);
        $this->db->table('clubora.chat_attachments')->where('id', $image)->update(['message_id' => $message->id]);
        $this->assertSame(0, app(ChatAttachments::class)->removeForDeletedMessage($this->tenant, $message->id));
        $this->command($id, 'update', ['image_attachment_id' => null]);
        $this->assertNotNull($this->attachment($image)->bytes_encrypted);
        $this->assertSame(0, app(ChatAttachments::class)->cleanupStaged($this->tenant));
        app(ChatControls::class)->edit($this->actor, $this->tenant, $message->id, 1, null);
        $this->assertNull($this->attachment($image)->bytes_encrypted);
        $this->assertSame('removed', $this->attachment($image)->state);
    }

    public function test_cleanup_validates_cutoff_and_limit_and_works_without_group_schema(): void
    {
        $id = $this->create(); $unused = $this->staged($id); $s = app(ChatAttachments::class);
        foreach ([['before' => now()], ['limit' => 0], ['limit' => 501]] as $options) {
            try { $s->cleanupStaged($this->tenant, ...$options); $this->fail('Unsafe cleanup input'); }
            catch (\InvalidArgumentException $e) { $this->assertNotNull($this->attachment($unused)->bytes_encrypted); }
        }
        $this->db->statement('DROP TABLE clubora.chat_groups');
        $this->assertSame(1, $s->cleanupStaged($this->tenant));
        $this->assertNull($this->attachment($unused)->bytes_encrypted);
    }

    public function test_late_scan_results_never_resurrect_cleaned_uploads_or_overwrite_bound_images(): void
    {
        $id = $this->create(); $image = $this->staged($id); $expired = $this->staged($id, ['state' => 'quarantine']);
        $rejected = $this->staged($id, ['state' => 'quarantine', 'created_at' => now()->toIso8601String()]);
        $this->command($id, 'update', ['image_attachment_id' => $image]);
        $s = app(ChatAttachments::class);
        $this->assertSame(1, $s->cleanupStaged($this->tenant));
        $this->assertSame(['id' => $expired, 'state' => 'removed'], $s->finishScan($this->actor, $this->tenant, $expired, ['clean' => true, 'version' => 'Synthetic scanner']));
        $this->assertNull($this->attachment($expired)->bytes_encrypted);
        $this->assertSame(['id' => $image, 'state' => 'clean'], $s->finishScan($this->actor, $this->tenant, $image, ['clean' => false, 'version' => 'Late verdict']));
        $this->assertNotNull($this->attachment($image)->bytes_encrypted);
        $this->assertSame(['id' => $rejected, 'state' => 'rejected'], $s->finishScan($this->actor, $this->tenant, $rejected, ['clean' => false, 'version' => 'Synthetic scanner']));
        $this->assertNull($this->attachment($rejected)->bytes_encrypted);
        $this->assertSame('Synthetic scanner', $this->attachment($rejected)->scanner_version);
    }

    public function test_legacy_direct_chat_attachment_send_and_delete_work_without_group_schema(): void
    {
        $s = app(ChatService::class);
        $chat = $s->direct($this->actor, $this->tenant, 2);
        $image = $this->staged((int) $chat->id);
        $this->db->statement('DROP TABLE clubora.chat_groups');
        $this->assertSame($image, app(ChatAttachments::class)->ready($this->actor, $this->tenant, $chat->id, $image)->id);
        $message = $s->send($this->actor, $this->tenant, $chat->id, ['client_id' => (string) Str::uuid(), 'text' => 'Legacy upload', 'attachment_id' => $image]);
        $this->assertSame($message->id, $this->attachment($image)->message_id);
        $this->assertNotNull($this->attachment($image)->bytes_encrypted);
        app(ChatControls::class)->edit($this->actor, $this->tenant, $message->id, 1, null);
        $this->assertNull($this->attachment($image)->bytes_encrypted);
        $this->assertSame('removed', $this->attachment($image)->state);
    }

    public function test_board_settings_are_available_before_opt_in_without_automatic_membership_or_pii(): void
    {
        $this->boardFunctions(); $s = app(ChatGroupSystemSettings::class); $office = Account::findOrFail(2);
        config(['clubunio-chat-groups.enabled' => false, 'clubunio-chat-groups.tenant_ids' => []]);
        $this->assertTrue($s->canConfigure($office, $this->tenant));
        $snapshot = $s->snapshot($office, $this->tenant);
        $this->assertSame([], $snapshot['function_ids']);
        $this->assertSame([['id' => 5, 'name' => 'Chair'], ['id' => 6, 'name' => 'Treasury']], $snapshot['choices']);
        foreach (['Creator', 'Foreign function', 'Inactive function'] as $private) $this->assertStringNotContainsString($private, json_encode($snapshot));
        $saved = $s->save($office, $this->tenant, ['function_ids' => [5], 'fingerprint' => $snapshot['fingerprint']]);
        $this->assertTrue($saved['changed']);
        $this->assertSame([5], $saved['function_ids']);
        $this->assertFalse(config('clubunio-chat-groups.enabled'));
        $this->assertSame([], config('clubunio-chat-groups.tenant_ids'));
        $this->assertSame([], app(ChatGroups::class)->provision($this->actor, $this->tenant));
        $this->assertFalse(app(ChatGroups::class)->systemAllowed($office, $this->tenant, 'board'));
        $audit = $this->db->table('clubora.object_changes')->first();
        $this->assertSame('chat_board_functions', $audit->object_type);
        $this->assertSame(10, $audit->tenant_id);
        $this->assertSame(2, $audit->actor_id);
        $this->assertSame(['function_ids' => []], json_decode($audit->before_value, true));
        $this->assertSame(['function_ids' => [5]], json_decode($audit->after_value, true));
    }

    public function test_configured_function_grants_and_revokes_board_read_send_and_push_not_admin_access(): void
    {
        $this->boardFunctions(); $s = app(ChatGroupSystemSettings::class); $office = Account::findOrFail(2);
        $this->db->table('clubora.member_functions')->insert(['tenant_id' => 10, 'member_id' => 11, 'club_function_id' => 5, 'active' => true]);
        $g = app(ChatGroups::class);
        $this->assertFalse($g->systemAllowed($this->actor, $this->tenant, 'board'));
        $first = $s->snapshot($office, $this->tenant);
        $saved = $s->save($office, $this->tenant, ['function_ids' => [5], 'fingerprint' => $first['fingerprint']]);
        $this->assertTrue($g->systemAllowed($this->actor, $this->tenant, 'board'));
        $board = $g->provision($this->actor, $this->tenant)[0];
        $chat = app(ChatService::class);
        $message = $chat->send($this->actor, $this->tenant, $board, ['client_id' => (string) Str::uuid(), 'text' => 'Board only']);
        $this->assertNotEmpty($chat->messages($this->actor, $this->tenant, $board)['data']);
        $this->assertNotNull(app(ChatPushPublications::class)->source($this->tenant, $message->id));
        $this->denies(404, fn () => $chat->chat(Account::findOrFail(4), $this->tenant, $board));
        // Replacing the selected function revokes old assignments immediately.
        $saved = $s->save($office, $this->tenant, ['function_ids' => [6], 'fingerprint' => $saved['fingerprint']]);
        $this->assertFalse($g->systemAllowed($this->actor, $this->tenant, 'board'));
        $this->denies(404, fn () => $chat->messages($this->actor, $this->tenant, $board));
        $this->denies(404, fn () => $chat->send($this->actor, $this->tenant, $board, ['client_id' => (string) Str::uuid(), 'text' => 'No longer authorized']));
        $this->assertNull(app(ChatPushPublications::class)->source($this->tenant, $message->id));
        $s->save($office, $this->tenant, ['function_ids' => [], 'fingerprint' => $saved['fingerprint']]);
        $this->assertSame(0, $this->db->table('clubora.chat_board_functions')->count());
        Http::assertNothingSent();
    }

    public function test_board_settings_reject_profile_foreign_inactive_api_and_simulated_administrators(): void
    {
        $this->boardFunctions(); $s = app(ChatGroupSystemSettings::class); $office = Account::findOrFail(2);
        $this->db->table('clubora.access_profiles')->update(['permissions' => '["chat.view","chat.send","chat.groups","chat.create_group","chat.moderate"]']);
        $this->assertFalse($s->canConfigure($this->actor, $this->tenant));
        $this->denies(403, fn () => $s->snapshot($this->actor, $this->tenant));
        $this->denies(403, fn () => $s->save($this->actor, $this->tenant, []));
        $this->denies(403, fn () => $s->snapshot($office, Tenant::findOrFail(20)));
        $snapshot = $s->snapshot($office, $this->tenant);
        foreach ([[7], [9], [999]] as $ids) $this->denies(422, fn () => $s->save($office, $this->tenant,
            ['function_ids' => $ids, 'fingerprint' => $snapshot['fingerprint']]));
        $this->assertSame(0, $this->db->table('clubora.object_changes')->count());
        $this->db->table('clubora.accounts')->where('id', 2)->update(['active' => false]);
        $this->denies(403, fn () => $s->snapshot($office, $this->tenant));
        $this->db->table('clubora.accounts')->where('id', 2)->update(['active' => true, 'api_only' => true]);
        $this->denies(403, fn () => $s->snapshot($office, $this->tenant));
        $this->db->table('clubora.accounts')->where('id', 2)->update(['api_only' => false]);
        request()->attributes->set('clubunio_impersonation', (object) ['tenant_id' => 10, 'target_id' => 2]);
        $this->denies(403, fn () => $s->snapshot($office, $this->tenant));
    }

    public function test_board_settings_role_revocation_is_fresh_even_inside_a_read_scope(): void
    {
        $this->boardFunctions(); $s = app(ChatGroupSystemSettings::class); $office = Account::findOrFail(2);
        request()->setMethod('GET');
        app(ChatAccess::class)->duringRead($office, $this->tenant, function () use ($s, $office) {
            $snapshot = $s->snapshot($office, $this->tenant);
            $this->assertTrue($s->canConfigure($office, $this->tenant));
            $this->db->table('clubora.tenant_accounts')->where('account_id', 2)->update(['role' => 'profile', 'access_profile_id' => 100]);
            $this->assertFalse($s->canConfigure($office, $this->tenant));
            $this->denies(403, fn () => $s->save($office, $this->tenant, ['function_ids' => [5], 'fingerprint' => $snapshot['fingerprint']]));
        });
        $this->assertSame(0, $this->db->table('clubora.chat_board_functions')->count());
    }

    public function test_board_settings_conflicts_are_not_overwritten_and_equal_retries_do_not_duplicate_audit(): void
    {
        $this->boardFunctions(); $s = app(ChatGroupSystemSettings::class); $office = Account::findOrFail(2); $admin = Account::findOrFail(4);
        $old = $s->snapshot($office, $this->tenant);
        $first = $s->save($office, $this->tenant, ['function_ids' => [5], 'fingerprint' => $old['fingerprint']]);
        $this->denies(409, fn () => $s->save($admin, $this->tenant, ['function_ids' => [6], 'fingerprint' => $old['fingerprint']]));
        $retry = $s->save($office, $this->tenant, ['function_ids' => [5], 'fingerprint' => $old['fingerprint']]);
        $this->assertFalse($retry['changed']);
        $this->assertSame($first['fingerprint'], $retry['fingerprint']);
        $this->assertSame(1, $this->db->table('clubora.object_changes')->count());
        $foreign = $s->snapshot(Account::findOrFail(9), Tenant::findOrFail(20));
        $this->assertNotSame($old['fingerprint'], $foreign['fingerprint']);
        $this->assertSame([['id' => 9, 'name' => 'Foreign function']], $foreign['choices']);
    }

    public function test_board_settings_mapping_and_audit_are_one_transaction(): void
    {
        $this->boardFunctions(); $s = app(ChatGroupSystemSettings::class); $office = Account::findOrFail(2);
        $snapshot = $s->snapshot($office, $this->tenant);
        $this->db->unprepared("CREATE TRIGGER clubora.reject_mapping_audit BEFORE INSERT ON object_changes BEGIN SELECT RAISE(ABORT, 'synthetic board audit failure'); END");
        try { $s->save($office, $this->tenant, ['function_ids' => [5], 'fingerprint' => $snapshot['fingerprint']]); $this->fail('Expected rollback'); }
        catch (\Illuminate\Database\QueryException $e) { $this->assertStringContainsString('synthetic board audit failure', $e->getMessage()); }
        $this->assertSame([], $s->snapshot($office, $this->tenant)['function_ids']);
        $this->assertSame(0, $this->db->table('clubora.object_changes')->count());
    }

    public function test_board_settings_web_and_mobile_read_adapters_use_the_same_scoped_snapshot_and_named_route(): void
    {
        $this->boardFunctions(); $office = Account::findOrFail(2);
        $request = Request::create('/chat-data/group-system-settings', 'GET');
        $dispatch = new \ReflectionMethod(\App\ClubUnio\Http\WebChatController::class, 'dispatch');
        $web = $dispatch->invoke(app(\App\ClubUnio\Http\WebChatController::class), $request, $office, $this->tenant, 'group-system-settings', null);
        $mobile = Request::create('/api/mobile/v1/clubs/10/chat-groups/system-settings', 'GET');
        $mobile->attributes->set('mobile.actor', $office); $mobile->attributes->set('mobile.tenant', $this->tenant);
        $response = app(\App\ClubUnio\Mobile\ChatGroupController::class)->systemSettings($mobile);
        $this->assertSame($web, $response->getData(true));
        $routes = app('router')->getRoutes(); $routes->refreshNameLookups();
        $route = $routes->getByName('clubunio.mobile.chat-groups.system-settings');
        $this->assertNotNull($route);
        $this->assertContains('GET', $route->methods());
        $this->assertContains('POST', $route->methods());
        $this->assertStringEndsWith('/chat-groups/system-settings', $route->uri());
    }

    public function test_board_settings_recheck_role_after_lock_and_function_activity_after_selection(): void
    {
        $this->boardFunctions(); $s = app(ChatGroupSystemSettings::class); $office = Account::findOrFail(2);
        $snapshot = $s->snapshot($office, $this->tenant);
        $this->db->table('clubora.club_functions')->where('id', 5)->update(['active' => false]);
        $this->denies(422, fn () => $s->save($office, $this->tenant, ['function_ids' => [5], 'fingerprint' => $snapshot['fingerprint']]));
        $this->db->table('clubora.club_functions')->where('id', 5)->update(['active' => true]);
        $armed = true;
        $this->db->listen(function ($event) use (&$armed) {
            if (!$armed || !str_contains($event->sql, 'from "clubora"."tenants"')) return;
            $armed = false;
            $this->db->table('clubora.tenant_accounts')->where('tenant_id', 10)->where('account_id', 2)
                ->update(['role' => 'profile', 'access_profile_id' => 100]);
        });
        $this->denies(403, fn () => $s->save($office, $this->tenant, ['function_ids' => [5], 'fingerprint' => $snapshot['fingerprint']]));
        $this->assertFalse($armed, 'Revocation was injected after the tenant lock query, not before pre-authorization');
        $this->assertSame(0, $this->db->table('clubora.chat_board_functions')->count());
        $this->assertSame(0, $this->db->table('clubora.object_changes')->count());
    }
}

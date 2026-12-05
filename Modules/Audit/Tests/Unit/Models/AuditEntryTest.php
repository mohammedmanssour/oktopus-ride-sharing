<?php

namespace Modules\Audit\Tests\Unit\Models;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Modules\Audit\Exceptions\AuditEntryAppendOnlyException;
use Modules\Audit\Models\AuditEntry;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AuditEntryTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function a_saved_entry_refuses_an_update(): void
    {
        $entry = AuditEntry::factory()->create(['action' => 'user.admin_granted']);

        try {
            $entry->update(['action' => 'city.created']);
            $this->fail('An audit entry update was not refused.');
        } catch (AuditEntryAppendOnlyException) {
        }

        $this->assertSame('user.admin_granted', $entry->fresh()->action);
    }

    #[Test]
    public function a_saved_entry_refuses_a_delete(): void
    {
        $entry = AuditEntry::factory()->create();

        try {
            $entry->delete();
            $this->fail('An audit entry delete was not refused.');
        } catch (AuditEntryAppendOnlyException) {
        }

        $this->assertTrue(AuditEntry::query()->whereKey($entry->id)->exists());
    }

    #[Test]
    public function a_saved_entry_refuses_an_update_or_a_delete_with_model_events_off(): void
    {
        $entry = AuditEntry::factory()->create();

        AuditEntry::withoutEvents(function () use ($entry): void {
            foreach ([fn () => $entry->update(['action' => 'city.created']), fn () => $entry->delete()] as $change) {
                try {
                    $change();
                    $this->fail('An audit entry change was not refused.');
                } catch (AuditEntryAppendOnlyException) {
                }
            }
        });

        $this->assertSame('user.admin_granted', $entry->fresh()->action);
    }

    #[Test]
    public function the_audit_table_has_no_updated_at(): void
    {
        $this->assertTrue(Schema::hasColumn('audit_entries', 'created_at'));
        $this->assertFalse(Schema::hasColumn('audit_entries', 'updated_at'));
    }
}

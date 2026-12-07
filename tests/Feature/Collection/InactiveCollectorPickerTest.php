<?php

namespace Tests\Feature\Collection;

use App\Models\User;
use App\Services\Access\AccessControlService;
use App\Services\Collection\CollectorService;
use App\Support\Permissions;
use DomainException;

/** User nonaktif tidak muncul / tidak bisa dipilih di inputan, tetapi riwayat tetap utuh. */
class InactiveCollectorPickerTest extends CollectionTestCase
{
    public function test_inactive_collector_disappears_from_pickers_and_cannot_be_assigned(): void
    {
        $customer = $this->customerIn('Kalikatir');
        $budi = $this->collector('Budi Aktif');
        $sari = $this->collector('Sari Nonaktif');
        $sari->update(['status' => 'nonaktif']);

        $collectors = $this->assignments()->activeCollectors();
        $this->assertTrue($collectors->contains('id', $budi->id));
        $this->assertFalse($collectors->contains('id', $sari->id));

        $this->actingAs($this->admin)->get(route('collection.assignments.index'))->assertOk()
            ->assertSee('Budi Aktif')->assertDontSee('Sari Nonaktif');

        $this->expectException(DomainException::class);
        $this->assignments()->assign($this->nov, [$customer->id], $sari->id, null, $this->admin);
    }

    public function test_inactive_user_cannot_be_appointed_as_collector(): void
    {
        $user = User::factory()->create(['name' => 'Tono Nonaktif', 'status' => 'nonaktif']);

        $this->actingAs($this->admin)->get(route('collection.collectors.index'))->assertOk()->assertDontSee('Tono Nonaktif');

        $this->expectExceptionMessage('nonaktif');
        app(CollectorService::class)->appoint($user, null, null, $this->admin);
    }

    public function test_user_access_list_hides_inactive_by_default_and_only_allows_revoking_roles(): void
    {
        $super = User::factory()->create(['role' => 'superadmin']);
        $inactive = User::factory()->withBillingRole(Permissions::OPERATOR)->create(['name' => 'Rina Nonaktif', 'status' => 'nonaktif']);
        User::factory()->create(['name' => 'Dedi Aktif']);

        $this->actingAs($super)->get(route('users.index'))->assertOk()->assertSee('Dedi Aktif')->assertDontSee('Rina Nonaktif');
        $this->get(route('users.index', ['status' => 'nonaktif']))->assertOk()->assertSee('Rina Nonaktif')->assertDontSee('Dedi Aktif');

        $access = app(AccessControlService::class);
        $access->updateUserRoles($inactive, [], $super); // mencabut boleh
        $this->assertSame([], $inactive->fresh()->getRoleNames()->all());

        $this->expectException(DomainException::class);
        $access->updateUserRoles($inactive->fresh(), [Permissions::OPERATOR], $super);
    }
}

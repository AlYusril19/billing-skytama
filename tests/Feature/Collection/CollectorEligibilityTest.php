<?php

namespace Tests\Feature\Collection;

use App\Models\CollectionAssignment;
use App\Models\CollectionReceipt;
use App\Models\Collector;
use App\Models\Payment;
use App\Models\User;
use App\Services\Collection\CollectorService;
use App\Support\Permissions;
use DomainException;

/**
 * Admin & operator mencatat pembayaran langsung tanpa persetujuan, jadi tidak boleh
 * menjadi petugas kolektif. Setoran petugas disahkan admin ATAU operator.
 */
class CollectorEligibilityTest extends CollectionTestCase
{
    public function test_admin_and_operator_cannot_be_appointed_as_collector(): void
    {
        $admin2 = User::factory()->withBillingRole(Permissions::ADMIN)->create(['name' => 'Admin Dua']);
        $operator = User::factory()->withBillingRole(Permissions::OPERATOR)->create(['name' => 'Operator Satu']);
        $staff = User::factory()->withoutAccess()->create(['name' => 'Staff Gudang']);

        foreach ([$admin2, $operator] as $user) {
            $this->actingAs($this->admin)->post(route('collection.collectors.store'), ['user_id' => $user->id])->assertSessionHas('error');
            $this->assertFalse(Collector::where('user_id', $user->id)->exists());
            $this->assertFalse($user->fresh()->hasRole(Permissions::COLLECTOR));
        }

        // Hanya user tanpa hak bayar langsung yang muncul di pilihan.
        $this->actingAs($this->admin)->get(route('collection.collectors.index'))->assertOk()
            ->assertSee('<option value="'.$staff->id.'"', false)
            ->assertDontSee('<option value="'.$admin2->id.'"', false)
            ->assertDontSee('<option value="'.$operator->id.'"', false);

        $this->actingAs($this->admin)->post(route('collection.collectors.store'), ['user_id' => $staff->id])->assertSessionHas('success');
        $this->assertTrue($staff->fresh()->hasRole(Permissions::COLLECTOR));

        // Superadmin Gudang juga tidak boleh.
        $this->expectException(DomainException::class);
        app(CollectorService::class)->appoint(User::factory()->create(['role' => 'superadmin']), null, null, $this->admin);
    }

    public function test_collector_later_given_admin_role_cannot_receive_new_tasks(): void
    {
        $customer = $this->customerIn('Kalikatir');
        $this->generateBillings($this->nov);
        $budi = $this->collector('Budi');
        $budi->assignRole(Permissions::ADMIN);

        $this->assertFalse($this->assignments()->activeCollectors()->contains('id', $budi->id));
        $this->actingAs($this->admin)->post(route('collection.assignments.assign'), [
            'billing_period_id' => $this->nov->id, 'customer_ids' => [$customer->id], 'collector_user_id' => $budi->id,
        ])->assertSessionHas('error');
        $this->assertSame(0, CollectionAssignment::count());

        $this->actingAs($this->admin)->get(route('collection.collectors.index'))->assertSee('Admin / operator: tidak boleh kolektif');
    }

    public function test_release_ends_pic_and_unassigns_tasks_keeping_history(): void
    {
        $a = $this->customerIn('Kalikatir', ['name' => 'Andi Kalikatir']);
        $b = $this->customerIn('Gondang', ['name' => 'Citra Gondang']);
        $this->generateBillings($this->nov);
        $budi = $this->collector('Budi');
        $this->assignments()->setVillagePic(['Kalikatir'], $budi->id, null, $this->admin);
        $this->assignments()->assign($this->nov, [$b->id], $budi->id, 'darurat', $this->admin);

        $result = $this->assignments()->release($budi->id, $this->admin);

        $this->assertSame(['pics' => 1, 'released' => 1], $result);
        $this->assertSame(0, CollectionAssignment::active()->where('collector_user_id', $budi->id)->count());
        $this->assertEqualsCanonicalizing([$a->id, $b->id], CollectionAssignment::active()->whereNull('collector_user_id')->pluck('customer_id')->all());
        $this->assertSame(2, CollectionAssignment::where('collector_user_id', $budi->id)->whereNotNull('ended_at')->count());

        app(CollectorService::class)->deactivate(Collector::where('user_id', $budi->id)->sole(), $this->admin);
        $this->assertFalse(Collector::where('user_id', $budi->id)->sole()->is_active);
    }

    public function test_operator_can_approve_collector_receipt(): void
    {
        $customer = $this->customerIn('Kalikatir');
        $this->generateBillings($this->nov);
        $budi = $this->collector('Budi');
        $this->assignments()->assign($this->nov, [$customer->id], $budi->id, null, $this->admin);
        $task = CollectionAssignment::active()->sole();

        $this->actingAs($budi)->post(route('collection.my.report', $task), [
            'outcome' => 'paid', 'amount' => 150000, 'received_at' => today()->toDateString(), 'payment_method' => 'cash',
        ])->assertSessionHasNoErrors();

        $operator = User::factory()->withBillingRole(Permissions::OPERATOR)->create();
        $this->assertTrue($operator->can('collection.approve-payment'));
        $this->actingAs($operator)->get(route('collection.receipts.index'))->assertOk();
        $this->actingAs($operator)->post(route('collection.receipts.approve', CollectionReceipt::sole()))->assertSessionHas('success');

        $this->assertSame('approved', CollectionReceipt::sole()->status);
        $this->assertSame($operator->id, Payment::sole()->created_by);
    }
}

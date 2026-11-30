<?php

namespace Tests\Feature\Collection;

use App\Models\Billing;
use App\Models\CollectionAssignment;
use App\Models\CollectionVillagePic;
use App\Models\Collector;
use App\Models\CustomerDeposit;
use App\Services\Collection\CollectionPerformanceService;
use App\Services\Collection\CollectorService;
use App\Services\Deposit\DepositService;
use App\Services\Payment\PaymentService;
use DomainException;

/** Penugasan: individual, desa, PIC, override, pindah, periode, outstanding aktual. */
class AssignmentTest extends CollectionTestCase
{
    public function test_individual_assignment_of_several_customers_with_snapshot(): void
    {
        $a = $this->customerIn('Kalikatir');
        $b = $this->customerIn('Gondang');
        $this->generateBillings($this->nov);
        $budi = $this->collector('Budi');

        $this->actingAs($this->admin)->post(route('collection.assignments.assign'), [
            'billing_period_id' => $this->nov->id, 'customer_ids' => [$a->id, $b->id], 'collector_user_id' => $budi->id, 'notes' => 'Prioritas',
        ])->assertSessionHas('success');

        $rows = CollectionAssignment::active()->orderBy('customer_id')->get();
        $this->assertCount(2, $rows);
        $this->assertSame([$budi->id, $budi->id], $rows->pluck('collector_user_id')->all());
        $this->assertSame(['individual', 'individual'], $rows->pluck('source')->all());
        $this->assertSame('150000.00', (string) $rows[0]->responsibility_amount);
        $this->assertSame('Kalikatir', $rows[0]->village_name);
        $this->assertSame('Prioritas', $rows[0]->notes);
        $this->assertSame($this->admin->id, $rows[0]->assigned_by);
        $this->assertSame(1, $rows[0]->billings()->count());
    }

    public function test_village_pic_assigns_customers_and_unassigned_are_listed(): void
    {
        $k1 = $this->customerIn('Kalikatir', ['name' => 'Andi Kalikatir']);
        $k2 = $this->customerIn('  KALIKATIR ', ['name' => 'Bayu Kalikatir']);
        $g = $this->customerIn('Gondang', ['name' => 'Citra Gondang']);
        $none = $this->customerIn(null, ['name' => 'Dewi Tanpa Desa']);
        $this->generateBillings($this->nov);
        $budi = $this->collector('Budi');

        $this->assignments()->setVillagePic(['Kalikatir'], $budi->id, null, $this->admin);
        $result = $this->assignments()->generate($this->nov, $this->admin);

        // PIC langsung mengambil 2 pelanggan Kalikatir; daftar periode menambah 2 sisanya.
        $this->assertSame(2, $result['created']);
        $this->assertSame(2, $result['unassigned']);
        $this->assertSame(4, CollectionAssignment::active()->count());
        $this->assertSame([$k1->id, $k2->id], CollectionAssignment::active()->where('collector_user_id', $budi->id)->orderBy('customer_id')->pluck('customer_id')->all());
        $this->assertSame('village', CollectionAssignment::where('customer_id', $k1->id)->value('source'));
        $this->assertNull(CollectionAssignment::where('customer_id', $g->id)->value('collector_user_id'));
        $this->assertNull(CollectionAssignment::where('customer_id', $none->id)->value('collector_user_id'));

        $this->actingAs($this->admin)->get(route('collection.assignments.index', ['periode' => $this->nov->id, 'petugas' => 'none']))
            ->assertOk()->assertSee($g->name)->assertSee($none->name)->assertDontSee($k1->name);
    }

    public function test_several_villages_for_one_collector_and_pic_change_keeps_history(): void
    {
        $k = $this->customerIn('Kalikatir');
        $g = $this->customerIn('Gondang');
        $this->generateBillings($this->nov);
        $budi = $this->collector('Budi');
        $sari = $this->collector('Sari');

        $this->actingAs($this->admin)->post(route('collection.villages.store'), ['villages' => ['Kalikatir', 'Gondang'], 'collector_user_id' => $budi->id])->assertSessionHas('success');
        $this->assignments()->generate($this->nov, $this->admin);
        $this->assertSame(2, CollectionAssignment::active()->where('collector_user_id', $budi->id)->count());

        // Penugasan darurat Gondang ke petugas lain → tidak ikut saat PIC desa berganti.
        $tono = $this->collector('Tono');
        $this->assignments()->assign($this->nov, [$g->id], $tono->id, 'khusus', $this->admin);
        $this->assignments()->setVillagePic(['Gondang', 'Kalikatir'], $sari->id, 'rotasi', $this->admin);

        $this->assertSame($sari->id, CollectionAssignment::active()->where('customer_id', $k->id)->value('collector_user_id'));
        $this->assertSame($tono->id, CollectionAssignment::active()->where('customer_id', $g->id)->value('collector_user_id'));

        // Riwayat: penugasan & PIC lama tetap ada (ditutup).
        $old = CollectionAssignment::where('customer_id', $k->id)->whereNotNull('ended_at')->sole();
        $this->assertSame($budi->id, $old->collector_user_id);
        $this->assertSame('village_pic_changed', $old->end_reason);
        $this->assertSame(2, CollectionVillagePic::whereNotNull('ended_at')->count());
        $this->assertSame(2, CollectionVillagePic::whereNull('ended_at')->where('collector_user_id', $sari->id)->count());
    }

    public function test_only_one_active_pic_per_customer_and_period(): void
    {
        $c = $this->customerIn('Kalikatir');
        $this->generateBillings($this->nov);
        $budi = $this->collector('Budi');
        $sari = $this->collector('Sari');

        $this->assignments()->assign($this->nov, [$c->id], $budi->id, null, $this->admin);
        $this->assignments()->assign($this->nov, [$c->id], $sari->id, null, $this->admin);

        $this->assertSame(1, CollectionAssignment::active()->where('customer_id', $c->id)->count());
        $this->assertSame(2, CollectionAssignment::where('customer_id', $c->id)->count());
        $this->assertSame($sari->id, CollectionAssignment::active()->where('customer_id', $c->id)->value('collector_user_id'));
    }

    public function test_customer_with_several_billings_and_next_period_list(): void
    {
        $c = $this->customerIn('Kalikatir');
        $this->generateBillings($this->nov);
        $budi = $this->collector('Budi');
        $this->assignments()->assign($this->nov, [$c->id], $budi->id, null, $this->admin);

        $dec = $this->decPeriod();
        $this->generateBillings($dec);
        $this->assignments()->generate($dec, $this->admin);

        $active = CollectionAssignment::active()->where('customer_id', $c->id)->sole();
        $this->assertSame($dec->id, $active->billing_period_id);
        $this->assertSame(2, $active->billings()->count());
        $this->assertSame('300000.00', (string) $active->responsibility_amount);
        // Penugasan darurat tidak dibawa ke periode berikutnya (desa tanpa PIC → belum ada petugas).
        $this->assertNull($active->collector_user_id);
        $this->assertSame('next_period', CollectionAssignment::where('billing_period_id', $this->nov->id)->value('end_reason'));
    }

    public function test_setting_village_pic_makes_all_village_customers_his_responsibility(): void
    {
        $k1 = $this->customerIn('Kalikatir', ['name' => 'Andi Kalikatir']);
        $k2 = $this->customerIn('kalikatir ', ['name' => 'Bayu Kalikatir']);
        $g = $this->customerIn('Gondang', ['name' => 'Citra Gondang']);
        $this->generateBillings($this->nov);
        $sari = $this->collector('Sari');

        // Tanpa klik "Buat Daftar": menetapkan PIC langsung memasukkan semua pelanggan desa.
        $this->actingAs($this->admin)->post(route('collection.villages.store'), ['villages' => ['Kalikatir'], 'collector_user_id' => $sari->id])
            ->assertSessionHas('success');

        $this->assertEqualsCanonicalizing([$k1->id, $k2->id], CollectionAssignment::active()->where('collector_user_id', $sari->id)->pluck('customer_id')->all());
        $this->assertSame(['village'], CollectionAssignment::active()->distinct()->pluck('source')->all());
        $this->assertFalse(CollectionAssignment::where('customer_id', $g->id)->exists());
    }

    public function test_sync_claims_customers_for_pics_set_before_the_rule(): void
    {
        $k = $this->customerIn('Kalikatir', ['name' => 'Andi Kalikatir']);
        $sari = $this->collector('Sari');
        // PIC tercatat lebih dulu (belum ada tagihan), tagihan baru terbit sesudahnya.
        $this->assignments()->setVillagePic(['Kalikatir'], $sari->id, null, $this->admin);
        $this->generateBillings($this->nov);
        $this->assertSame(0, CollectionAssignment::count());

        $this->assertSame(1, $this->assignments()->syncVillagePics($this->admin));
        $this->assertSame($sari->id, CollectionAssignment::active()->where('customer_id', $k->id)->value('collector_user_id'));
        $this->assertSame(0, $this->assignments()->syncVillagePics($this->admin));
    }

    public function test_emergency_assignment_applies_only_to_that_period_then_returns_to_pic(): void
    {
        $c = $this->customerIn('Kalikatir', ['name' => 'Andi Kalikatir']);
        $this->generateBillings($this->nov);
        $sari = $this->collector('Sari');   // PIC desa
        $budi = $this->collector('Budi');   // pengganti darurat
        $this->assignments()->setVillagePic(['Kalikatir'], $sari->id, null, $this->admin);

        $this->actingAs($this->admin)->post(route('collection.assignments.assign'), [
            'billing_period_id' => $this->nov->id, 'customer_ids' => [$c->id], 'collector_user_id' => $budi->id, 'notes' => 'Sari sakit',
        ])->assertSessionHas('success');
        $nov = CollectionAssignment::active()->sole();
        $this->assertSame($budi->id, $nov->collector_user_id);
        $this->assertSame('individual', $nov->source);

        // Ganti PIC tidak mengambil alih penugasan darurat periode berjalan.
        $this->assertSame(0, $this->assignments()->setVillagePic(['Kalikatir'], $sari->id, null, $this->admin)['moved']);

        // Bulan berikutnya kembali ke PIC desa.
        $dec = $this->decPeriod();
        $this->generateBillings($dec);
        $this->assignments()->generate($dec, $this->admin);
        $next = CollectionAssignment::active()->sole();
        $this->assertSame($dec->id, $next->billing_period_id);
        $this->assertSame($sari->id, $next->collector_user_id);
        $this->assertSame('village', $next->source);

        // Mengembalikan ke PIC di periode berjalan = sumber PIC desa lagi.
        $this->assignments()->assign($dec, [$c->id], $budi->id, null, $this->admin);
        $this->assignments()->assign($dec, [$c->id], $sari->id, null, $this->admin);
        $this->assertSame('village', CollectionAssignment::active()->sole()->source);
    }

    public function test_partial_payment_and_allocated_deposit_reduce_outstanding_but_are_not_credited(): void
    {
        $c = $this->customerIn('Kalikatir');
        $this->actingAs($this->admin);
        app(DepositService::class)->record($c, ['amount' => 20000, 'received_date' => today()->toDateString(), 'payment_method' => 'cash']);
        $this->generateBillings($this->nov);
        $billing = $this->billingOf($c, $this->nov);
        $budi = $this->collector('Budi');

        // Deposit teralokasi otomatis saat generate → snapshot sudah berkurang.
        $this->assertSame(20000.0, (float) $billing->payments()->sum('amount'));
        $this->assignments()->assign($this->nov, [$c->id], $budi->id, null, $this->admin);
        $assignment = CollectionAssignment::active()->sole();
        $this->assertSame('130000.00', (string) $assignment->responsibility_amount);

        // Pembayaran parsial lewat kantor → outstanding turun, bukan hasil petugas.
        app(PaymentService::class)->record($billing->fresh(), ['amount' => 30000, 'payment_date' => today()->toDateString(), 'payment_method' => 'transfer'], $this->admin->id);
        $stats = app(CollectionPerformanceService::class)->assignmentStats(app(CollectionPerformanceService::class)->query()->find($assignment->id));

        $this->assertSame(100000.0, $stats['outstanding']);
        $this->assertSame(0.0, $stats['collected']);
        $this->assertSame(30000.0, $stats['other_channels']);
        $this->assertSame('partial', $stats['state']);
    }

    public function test_paid_customer_is_not_an_active_task_and_not_listed_again(): void
    {
        $c = $this->customerIn('Kalikatir');
        $this->generateBillings($this->nov);
        $budi = $this->collector('Budi');
        $this->assignments()->assign($this->nov, [$c->id], $budi->id, null, $this->admin);
        app(PaymentService::class)->record($this->billingOf($c, $this->nov), ['amount' => 150000, 'payment_date' => today()->toDateString(), 'payment_method' => 'cash'], $this->admin->id);

        $this->actingAs($budi)->get(route('collection.my.index'))->assertOk()->assertDontSee($c->name);
        $this->actingAs($this->admin)->get(route('collection.assignments.index', ['periode' => $this->nov->id, 'status' => 'paid']))->assertSee($c->name);

        $other = $this->customerIn('Gondang');
        $this->generateBillings($this->nov);
        $this->assertSame(1, $this->assignments()->generate($this->nov, $this->admin)['created']); // hanya customer baru
        $this->assertSame(0, $this->assignments()->assign($this->nov, [$c->id], $budi->id, null, $this->admin)['assigned'] + (Billing::where('customer_id', $c->id)->where('status', 'unpaid')->count()));
        $this->assertNotNull($other);
    }

    public function test_reassignment_does_not_change_previous_collector_history(): void
    {
        $c = $this->customerIn('Kalikatir');
        $this->generateBillings($this->nov);
        $budi = $this->collector('Budi');
        $sari = $this->collector('Sari');
        $this->assignments()->assign($this->nov, [$c->id], $budi->id, null, $this->admin);

        $performance = app(CollectionPerformanceService::class);
        $before = $performance->collectorSummary($budi->id, $this->nov);

        $first = CollectionAssignment::active()->sole();
        $this->actingAs($this->admin)->post(route('collection.assignments.move', $first), ['collector_user_id' => $sari->id])->assertRedirect();

        $after = $performance->collectorSummary($budi->id, $this->nov);
        $this->assertSame($before['responsibility'], $after['responsibility']);
        $this->assertSame(0, $after['customers']);
        $this->assertSame(1, $performance->collectorSummary($sari->id, $this->nov)['customers']);
        $this->assertSame('reassigned', $first->fresh()->end_reason);

        // Total tim tidak menggandakan tanggung jawab customer yang dipindah.
        $this->assertSame(150000.0, $performance->report($this->nov)['overall']['responsibility']);
    }

    public function test_cannot_deactivate_collector_with_active_assignments(): void
    {
        $c = $this->customerIn('Kalikatir');
        $this->generateBillings($this->nov);
        $budi = $this->collector('Budi');
        $this->assignments()->assign($this->nov, [$c->id], $budi->id, null, $this->admin);

        $this->expectException(DomainException::class);
        app(CollectorService::class)->deactivate(Collector::where('user_id', $budi->id)->sole(), $this->admin);
    }

    public function test_assigning_to_non_collector_is_rejected(): void
    {
        $c = $this->customerIn('Kalikatir');
        $this->generateBillings($this->nov);

        $this->actingAs($this->admin)->post(route('collection.assignments.assign'), [
            'billing_period_id' => $this->nov->id, 'customer_ids' => [$c->id], 'collector_user_id' => $this->admin->id,
        ])->assertSessionHas('error');
        $this->assertSame(0, CollectionAssignment::count());
        $this->assertSame(0, CustomerDeposit::count());
    }
}

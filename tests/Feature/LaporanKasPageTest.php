<?php

namespace Tests\Feature;

use App\Filament\Pages\LaporanKas;
use App\Filament\Resources\CashEntries\Pages\CreateCashEntry;
use App\Filament\Resources\CashEntries\Pages\EditCashEntry;
use App\Filament\Resources\CashEntries\Pages\ListCashEntries;
use App\Models\CashEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Actions\DeleteAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * Menguji halaman "Laporan Kas", menu "Arus Kas", dan pembatasan akses
 * (hanya Business Owner). "Hari ini" dibekukan di 29 Nov 2026 (WIB).
 */
class LaporanKasPageTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-11-29 12:00:00', 'Asia/Jakarta'));
        $this->withoutVite();
        Filament::setCurrentPanel('admin');

        $this->owner = $this->makeUser('owner');
        $this->staff = $this->makeUser('staff');
    }

    /* ---------------------------------------------------------------
     | Hak akses
     * ------------------------------------------------------------- */

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/admin/laporan-kas')->assertRedirect();
        $this->get('/admin/arus-kas')->assertRedirect();
    }

    public function test_staff_cannot_open_cash_pages(): void
    {
        $this->actingAs($this->staff);

        $this->get('/admin/laporan-kas')->assertForbidden();
        $this->get('/admin/arus-kas')->assertForbidden();
        $this->get('/admin/arus-kas/create')->assertForbidden();
    }

    public function test_staff_cannot_call_download_methods_directly(): void
    {
        $this->actingAs($this->staff);

        $this->expectException(HttpException::class);

        (new LaporanKas())->downloadFinance();
    }

    public function test_owner_can_open_cash_pages_and_existing_sales_report_still_works(): void
    {
        $this->actingAs($this->owner);

        $this->get('/admin/laporan-kas')->assertOk()->assertSee('Laporan Keuangan')->assertSee('Buku Kas Harian');
        $this->get('/admin/arus-kas')->assertOk();
        $this->get('/admin/arus-kas/create')->assertOk();

        // Fitur lama tidak terganggu.
        $this->get('/admin/laporan-penjualan')->assertOk();
    }

    /* ---------------------------------------------------------------
     | Halaman Laporan Kas
     * ------------------------------------------------------------- */

    public function test_owner_downloads_monthly_yearly_and_cashbook_files(): void
    {
        $this->actingAs($this->owner);

        // Bawaan form: bulan dan tahun berjalan.
        Livewire::test(LaporanKas::class)
            ->call('downloadFinance')
            ->assertHasNoErrors()
            ->assertFileDownloaded('laporan-keuangan-2026-11.xlsx');

        Livewire::test(LaporanKas::class)
            ->set('financeData.period', 'yearly')
            ->set('financeData.year', 2026)
            ->call('downloadFinance')
            ->assertFileDownloaded('laporan-keuangan-2026.xlsx');

        Livewire::test(LaporanKas::class)
            ->set('financeData.period', 'monthly')
            ->set('financeData.month', 3)
            ->set('financeData.year', 2026)
            ->call('downloadFinance')
            ->assertFileDownloaded('laporan-keuangan-2026-03.xlsx');

        // Bawaan Buku Kas: tanggal 1 sampai hari ini.
        Livewire::test(LaporanKas::class)
            ->call('downloadCashbook')
            ->assertHasNoErrors()
            ->assertFileDownloaded('buku-kas-2026-11-01_sd_2026-11-29.xlsx');
    }

    public function test_cashbook_filter_rejects_invalid_periods(): void
    {
        $this->actingAs($this->owner);

        // Tanggal akhir melewati hari ini.
        Livewire::test(LaporanKas::class)
            ->set('cashbookData.end_date', '2026-12-31')
            ->call('downloadCashbook')
            ->assertHasErrors(['cashbookData.end_date']);

        // Tanggal mulai setelah tanggal akhir.
        Livewire::test(LaporanKas::class)
            ->set('cashbookData.start_date', '2026-11-20')
            ->set('cashbookData.end_date', '2026-11-10')
            ->call('downloadCashbook')
            ->assertHasErrors(['cashbookData.end_date']);

        // Rentang 367 hari ditolak, 366 hari diterima.
        Livewire::test(LaporanKas::class)
            ->set('cashbookData.start_date', '2025-11-28')
            ->set('cashbookData.end_date', '2026-11-29')
            ->call('downloadCashbook')
            ->assertHasErrors(['cashbookData.end_date']);

        Livewire::test(LaporanKas::class)
            ->set('cashbookData.start_date', '2025-11-29')
            ->set('cashbookData.end_date', '2026-11-29')
            ->call('downloadCashbook')
            ->assertHasNoErrors()
            ->assertFileDownloaded('buku-kas-2025-11-29_sd_2026-11-29.xlsx');
    }

    public function test_finance_filter_rejects_year_outside_the_last_five_years(): void
    {
        $this->actingAs($this->owner);

        Livewire::test(LaporanKas::class)
            ->set('financeData.year', 2019)
            ->call('downloadFinance')
            ->assertHasErrors(['financeData.year']);
    }

    /* ---------------------------------------------------------------
     | Menu Arus Kas
     * ------------------------------------------------------------- */

    public function test_owner_can_create_an_entry_and_user_is_filled_automatically(): void
    {
        $this->actingAs($this->owner);

        Livewire::test(CreateCashEntry::class)
            ->fillForm([
                'entry_date' => '2026-11-10',
                'type' => CashEntry::TYPE_EXPENSE,
                'category' => 'Upah',
                'amount' => '25000.50',
                'description' => null,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $entry = CashEntry::query()->firstOrFail();

        $this->assertSame('2026-11-10', $entry->entry_date->toDateString());
        $this->assertSame('expense', $entry->type);
        $this->assertSame('Upah', $entry->category);
        $this->assertSame('25000.50', $entry->amount);
        $this->assertNull($entry->description);
        $this->assertSame($this->owner->id, $entry->user_id);
    }

    public function test_create_form_validation(): void
    {
        $this->actingAs($this->owner);

        $valid = [
            'entry_date' => '2026-11-10',
            'type' => CashEntry::TYPE_INCOME,
            'category' => CashEntry::CATEGORY_CAPITAL,
            'amount' => '1000',
        ];

        // Kategori harus sesuai jenis.
        Livewire::test(CreateCashEntry::class)
            ->fillForm(array_merge($valid, ['category' => 'Upah']))
            ->call('create')
            ->assertHasFormErrors(['category']);

        // Tanggal masa depan ditolak.
        Livewire::test(CreateCashEntry::class)
            ->fillForm(array_merge($valid, ['entry_date' => '2026-11-30']))
            ->call('create')
            ->assertHasFormErrors(['entry_date']);

        // Jumlah harus lebih dari 0.
        Livewire::test(CreateCashEntry::class)
            ->fillForm(array_merge($valid, ['amount' => '0']))
            ->call('create')
            ->assertHasFormErrors(['amount']);

        Livewire::test(CreateCashEntry::class)
            ->fillForm(array_merge($valid, ['amount' => '-5']))
            ->call('create')
            ->assertHasFormErrors(['amount']);

        // Kolom wajib.
        Livewire::test(CreateCashEntry::class)
            ->fillForm(['entry_date' => null, 'type' => null, 'category' => null, 'amount' => null])
            ->call('create')
            ->assertHasFormErrors(['entry_date', 'type', 'category', 'amount']);

        $this->assertSame(0, CashEntry::count());
    }

    public function test_owner_can_edit_delete_and_list_entries(): void
    {
        $this->actingAs($this->owner);

        $entry = CashEntry::factory()->expense('Upah')->create([
            'entry_date' => '2026-11-10',
            'amount' => 10000,
            'user_id' => $this->owner->id,
        ]);

        Livewire::test(ListCashEntries::class)
            ->assertCanSeeTableRecords([$entry]);

        Livewire::test(EditCashEntry::class, ['record' => $entry->getRouteKey()])
            ->fillForm(['amount' => '12500', 'category' => 'Biaya Operasional'])
            ->call('save')
            ->assertHasNoFormErrors();

        $entry->refresh();
        $this->assertSame('12500.00', $entry->amount);
        $this->assertSame('Biaya Operasional', $entry->category);
        $this->assertSame($this->owner->id, $entry->user_id);

        Livewire::test(EditCashEntry::class, ['record' => $entry->getRouteKey()])
            ->callAction(DeleteAction::class);

        $this->assertModelMissing($entry);
    }

    private function makeUser(string $role): User
    {
        return User::query()->create([
            'name' => ucfirst($role).' Test',
            'email' => $role.'-test@example.com',
            'password' => 'password',
            'role' => $role,
        ]);
    }
}

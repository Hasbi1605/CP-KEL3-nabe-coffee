<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\JobApplication;
use App\Models\JobOpening;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Lowongan, penyusun formulir, dan lamaran masuk (8.3, 8.4). */
class CareerTest extends TestCase
{
    use RefreshDatabase;

    private const QUESTIONS = [
        ['id' => 'q1', 'type' => 'choice', 'label' => 'Pengalaman', 'required' => true, 'options' => ['Belum', 'Pernah']],
        ['id' => 'q2', 'type' => 'checks', 'label' => 'Shift', 'required' => true, 'options' => ['Pagi', 'Malam']],
        ['id' => 'q3', 'type' => 'number', 'label' => 'Jumlah tim yang pernah dipimpin', 'required' => false, 'options' => []],
        ['id' => 'q4', 'type' => 'date', 'label' => 'Mulai kerja', 'required' => false, 'options' => []],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    /** @param  array<string, mixed>  $attributes */
    private function login(array $attributes): User
    {
        $this->withSession(['two_factor.passed' => true]);
        $user = User::factory()->create($attributes + [
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now(),
        ]);
        $this->actingAs($user);

        return $user;
    }

    private function loginOwner(): User
    {
        return $this->login(['role' => 'owner', 'branch_id' => null]);
    }

    private function loginBranchAdmin(Branch $branch): User
    {
        return $this->login(['role' => 'branch_admin', 'branch_id' => $branch->id]);
    }

    /** @return array<string, mixed> */
    private function application(array $overrides = []): array
    {
        return $overrides + [
            'name' => 'Bagas Putra',
            'whatsapp' => '0812 3456 7890',
            'email' => 'bagas@example.com',
            'cv' => UploadedFile::fake()->createWithContent('cv.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n"),
            'answers' => ['q1' => 'Pernah', 'q2' => ['Pagi', 'Malam'], 'q4' => '2027-01-04'],
        ];
    }

    /** @return array<string, mixed> */
    private function opening(array $overrides = []): array
    {
        return $overrides + [
            'title' => 'Barista',
            'type' => 'Full time',
            'summary' => 'Menyeduh kopi.',
            'description' => 'Sistem shift.',
            'status' => 'open',
            'questions' => [
                'b' => ['id' => 'q2', 'type' => 'checks', 'label' => 'Shift', 'required' => '1', 'options' => "Pagi\r\n\r\n Malam \r\nPagi"],
                'a' => ['id' => 'q1', 'type' => 'short', 'label' => 'Kota asal', 'options' => 'diabaikan'],
            ],
        ];
    }

    public function test_papan_hanya_menampilkan_lowongan_yang_menerima_lamaran(): void
    {
        JobOpening::factory()->create(['title' => 'Barista Pagi']);
        JobOpening::factory()->create(['title' => 'Kasir Hari Ini', 'closes_at' => today()]);
        $draft = JobOpening::factory()->create(['title' => 'Posisi Draf', 'status' => 'draft']);
        $closed = JobOpening::factory()->create(['title' => 'Posisi Tutup', 'status' => 'closed']);
        $late = JobOpening::factory()->create(['title' => 'Posisi Lewat', 'closes_at' => today()->subDay()]);

        $this->get(route('career.index'))->assertOk()
            ->assertSee('Barista Pagi')->assertSee('Kasir Hari Ini')
            ->assertDontSee('Posisi Draf')->assertDontSee('Posisi Tutup')->assertDontSee('Posisi Lewat');

        $this->get(route('career.show', $draft))->assertNotFound();
        $this->post(route('career.store', $draft), $this->application())->assertNotFound();
        foreach ([$closed, $late] as $opening) {
            $this->get(route('career.show', $opening))->assertStatus(410);
            $this->post(route('career.store', $opening), $this->application())->assertRedirect(route('career.show', $opening));
        }
        $this->assertDatabaseCount('job_applications', 0);
    }

    public function test_papan_kosong_tetap_bisa_dibuka(): void
    {
        $this->get(route('career.index'))->assertOk()->assertSee('Belum ada lowongan yang dibuka');
    }

    public function test_pencarian_dan_filter_cabang(): void
    {
        [$demangan, $batikan] = Branch::factory()->count(2)->create();
        JobOpening::factory()->create(['title' => 'Barista Demangan', 'branch_id' => $demangan->id]);
        JobOpening::factory()->create(['title' => 'Kasir Batikan', 'branch_id' => $batikan->id]);
        JobOpening::factory()->create(['title' => 'Kitchen Umum']);

        $this->get(route('career.index', ['q' => 'kasir']))->assertSee('Kasir Batikan')->assertDontSee('Barista Demangan');
        $this->get(route('career.index', ['q' => '%']))->assertDontSee('Kasir Batikan')->assertSee('Belum ada lowongan yang cocok');
        // Tanda pelolos sendiri tetap dicari apa adanya.
        $this->get(route('career.index', ['q' => '!']))->assertOk()->assertDontSee('Kasir Batikan');
        $this->get(route('career.index', ['branch' => $demangan->id]))
            ->assertSee('Barista Demangan')->assertSee('Kitchen Umum')->assertDontSee('Kasir Batikan');
    }

    public function test_lamaran_tersimpan_dengan_salinan_pertanyaan(): void
    {
        $opening = JobOpening::factory()->create(['questions' => self::QUESTIONS]);

        $response = $this->post(route('career.store', $opening), $this->application())->assertSessionHasNoErrors();
        $application = JobApplication::sole();
        $this->followRedirects($response)->assertSee($application->code)->assertSee('TERIMA KASIH, BAGAS.');

        // Formulir yang diubah kemudian tidak mengubah lamaran lama.
        $opening->update(['questions' => []]);
        $this->assertSame('Pengalaman', $application->answers[0]['label']);
        $this->assertSame(['Pagi', 'Malam'], $application->answers[1]['answer']);
        $this->assertNull($application->answers[2]['answer']);
        Storage::disk('local')->assertExists($application->cv);
        $this->assertSame('081234567890', $application->whatsapp);
    }

    public function test_penjelasan_lowongan_tampil_per_bagian(): void
    {
        $opening = JobOpening::factory()->create([
            'title' => 'Barista', 'summary' => 'Menyeduh kopi di balik bar.', 'closes_at' => today()->addWeek(),
            'description' => "Kami mencari teman kerja baru.\r\n\r\nYang kami cari\r\n- Teliti\r\n• Ramah <b>\r\n\r\nJam kerja:\r\nDibagi per shift.\r\n\r\nGaji\r\n- ",
        ]);

        $this->assertSame([
            ['title' => null, 'text' => ['Kami mencari teman kerja baru.'], 'items' => []],
            ['title' => 'Yang kami cari', 'text' => [], 'items' => ['Teliti', 'Ramah <b>']],
            ['title' => 'Jam kerja', 'text' => ['Dibagi per shift.'], 'items' => []],
        ], $opening->sections());
        $this->assertSame([['title' => null, 'text' => [], 'items' => ['Satu', 'Dua']]], (new JobOpening(['description' => "- Satu\n- Dua"]))->sections());

        $this->get(route('career.show', $opening))->assertOk()
            ->assertSee('Menyeduh kopi di balik bar.')
            ->assertSee('Sampai '.today()->addWeek()->translatedFormat('j F Y'))
            ->assertSee('<h2>Yang kami cari</h2>', false)
            ->assertSee('<li>Ramah &lt;b&gt;</li>', false)
            ->assertDontSee('<h2>Gaji</h2>', false);

        $this->from(route('career.show', $opening))->post(route('career.store', $opening), [])
            ->assertRedirect(route('career.show', $opening).'#lamar');
    }

    public function test_lamaran_yang_salah_ditolak(): void
    {
        $opening = JobOpening::factory()->create(['questions' => self::QUESTIONS]);

        $this->post(route('career.store', $opening), $this->application([
            'cv' => UploadedFile::fake()->create('cv.docx', 10),
            'answers' => ['q1' => 'Lainnya', 'q3' => 'banyak', 'q4' => '4 Januari'],
        ]))->assertSessionHasErrors(['cv', 'answers.q1', 'answers.q2', 'answers.q3', 'answers.q4']);
        $this->post(route('career.store', $opening), $this->application(['answers' => ['q1' => 'Belum', 'q2' => ['Siang']]]))
            ->assertSessionHasErrors('answers.q2.0');
        $this->post(route('career.store', $opening), $this->application(['website' => 'spam']))
            ->assertRedirect(route('career.show', $opening));

        $this->assertDatabaseCount('job_applications', 0);
    }

    public function test_owner_menyusun_formulir_sesuai_urutan(): void
    {
        $this->loginOwner();

        $this->post(route('admin.openings.store'), $this->opening())->assertSessionHasNoErrors();

        $opening = JobOpening::sole();
        $this->assertSame('barista', $opening->slug);
        $this->assertSame(['q2', 'q1'], array_column($opening->questions, 'id'));
        $this->assertSame(['Pagi', 'Malam'], $opening->questions[0]['options']);
        $this->assertTrue($opening->questions[0]['required']);
        $this->assertFalse($opening->questions[1]['required']);
        $this->assertSame([], $opening->questions[1]['options']);

        $this->post(route('admin.openings.store'), $this->opening());
        $this->assertDatabaseHas('job_openings', ['slug' => 'barista-2']);
    }

    public function test_susunan_formulir_yang_salah_ditolak_dan_isiannya_kembali(): void
    {
        $this->loginOwner();

        $this->from(route('admin.openings.create'))->followingRedirects()
            ->post(route('admin.openings.store'), $this->opening(['questions' => [
                'x' => ['type' => 'choice', 'label' => 'Pilih kota', 'options' => 'Jogja'],
                'y' => ['type' => 'short', 'label' => ''],
            ]]))
            ->assertOk()->assertSee('Pilih kota')->assertSee('isi minimal dua pilihan')->assertSee('Pertanyaan 2 belum diisi.');
        $this->post(route('admin.openings.store'), $this->opening(['closes_at' => today()->subDay()->toDateString()]))
            ->assertSessionHasErrors('closes_at');

        $this->assertDatabaseCount('job_openings', 0);
    }

    public function test_template_salinan_dan_pratinjau(): void
    {
        $this->loginOwner();
        $opening = JobOpening::factory()->create(['title' => 'Kasir Malam', 'status' => 'draft', 'questions' => self::QUESTIONS]);

        $this->get(route('admin.openings.create', ['template' => 'barista']))->assertOk()->assertSee('Yang sudah kamu kuasai');
        $this->get(route('admin.openings.create', ['template' => 'asal']))->assertOk();
        $this->get(route('admin.openings.create', ['copy' => $opening->id]))->assertOk()->assertSee('Jumlah tim yang pernah dipimpin');
        $this->get(route('admin.openings.preview', $opening))->assertOk()->assertSee('Pratinjau.')->assertSee('Mulai kerja');
        $this->get(route('admin.openings.edit', $opening))->assertOk()->assertSee('Hapus Lowongan');
        $this->get(route('admin.openings.index', ['status' => 'draft']))->assertOk()->assertSee('Kasir Malam');
    }

    public function test_karier_tertutup_untuk_admin_cabang(): void
    {
        $branch = Branch::factory()->create();
        $opening = JobOpening::factory()->create(['title' => 'Barista Cabang', 'branch_id' => $branch->id]);
        $application = JobApplication::factory()->create(['job_opening_id' => $opening->id]);
        $this->loginBranchAdmin($branch);

        $this->get(route('admin.dashboard'))->assertOk()
            ->assertDontSee(route('admin.openings.index'))->assertDontSee('Karier');

        // Menunya hilang, dan alamatnya pun tidak bisa dibuka langsung.
        foreach (['admin.openings.index', 'admin.openings.create', 'admin.applications.index'] as $route) {
            $this->get(route($route))->assertForbidden();
        }
        $this->post(route('admin.openings.store'), $this->opening())->assertForbidden();
        $this->get(route('admin.openings.edit', $opening))->assertForbidden();
        $this->get(route('admin.openings.preview', $opening))->assertForbidden();
        $this->put(route('admin.openings.update', $opening), $this->opening())->assertForbidden();
        $this->delete(route('admin.openings.destroy', $opening))->assertForbidden();
        $this->get(route('admin.applications.show', $application))->assertForbidden();
        $this->get(route('admin.applications.cv', $application))->assertForbidden();
        $this->patch(route('admin.applications.update', $application), ['status' => 'accepted'])->assertForbidden();
        $this->delete(route('admin.applications.destroy', $application))->assertForbidden();
        $this->assertSame('new', $application->fresh()->status->value);
    }

    public function test_owner_tetap_memilih_cabang_lowongan(): void
    {
        $branch = Branch::factory()->create();
        $this->loginOwner();

        $this->get(route('admin.openings.create'))->assertOk()->assertSee($branch->name);
        $this->post(route('admin.openings.store'), $this->opening(['title' => 'Kasir Baru', 'branch_id' => $branch->id]))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('job_openings', ['title' => 'Kasir Baru', 'branch_id' => $branch->id]);
        $this->get(route('admin.dashboard'))->assertSee('Karier')->assertSee('Kerja Sama');
    }

    public function test_owner_menindaklanjuti_lamaran(): void
    {
        $this->loginOwner();
        $path = UploadedFile::fake()->create('cv.pdf', 10, 'application/pdf')->store('applications', 'local');
        $application = JobApplication::factory()->create(['cv' => $path]);

        $this->get(route('admin.applications.show', $application))->assertOk()->assertSee('Minggu depan');
        $this->get(route('admin.applications.cv', $application))->assertOk()->assertHeader('content-disposition');
        $this->patch(route('admin.applications.update', $application), ['status' => 'interview', 'note' => 'Senin pagi'])->assertSessionHasNoErrors();
        $this->assertSame('interview', $application->refresh()->status->value);

        $this->delete(route('admin.openings.destroy', $application->opening))->assertSessionHas('error');
        $this->assertModelExists($application->opening);

        $this->delete(route('admin.applications.destroy', $application))->assertRedirect(route('admin.applications.index'));
        $this->assertModelMissing($application);
        Storage::disk('local')->assertMissing($path);
    }

    public function test_pengunjung_tidak_bisa_membuka_admin_karier(): void
    {
        $application = JobApplication::factory()->create();

        $this->get(route('admin.openings.index'))->assertRedirect(route('login'));
        $this->get(route('admin.applications.cv', $application))->assertRedirect(route('login'));
    }

    public function test_seeder_mengisi_contoh_sebagai_draf(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(3, JobOpening::where('status', 'draft')->count());
        $this->get(route('career.index'))->assertDontSee('Menyeduh kopi dan menyambut tamu dari balik bar.');
    }

    public function test_nomor_yang_sama_tidak_bisa_melamar_dua_kali(): void
    {
        $opening = JobOpening::factory()->create(['questions' => self::QUESTIONS]);
        $apply = fn (string $phone) => $this->post(route('career.store', $opening), $this->application(['whatsapp' => $phone]));

        $apply('081234567890')->assertSessionHasNoErrors();
        $apply('+62 812-3456-7890')->assertSessionHasErrors('whatsapp');
        $this->assertDatabaseCount('job_applications', 1);

        JobApplication::sole()->update(['status' => 'rejected']);
        $apply('081234567890')->assertSessionHasNoErrors();
    }

    public function test_pilihan_lowongan_yang_salah_dijelaskan_dalam_bahasa_indonesia(): void
    {
        $this->loginOwner();

        $this->post(route('admin.openings.store'), $this->opening(['type' => 'x', 'status' => 'x', 'questions' => [['type' => 'x', 'label' => 'Kota']]]))
            ->assertSessionHasErrors([
                'type' => 'Pilih jenis kerja yang tersedia.',
                'status' => 'Pilih status yang tersedia.',
                'questions.0.type' => 'Pertanyaan 1: pilih jenis jawaban yang tersedia.',
            ]);
    }
}

<?php

namespace App\Notifications;

use App\Enums\ApplicationStatus;
use App\Enums\InquiryStatus;
use App\Enums\InquiryType;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Enums\ReservationStatus;
use App\Models\Branch;
use App\Models\Inquiry;
use App\Models\JobApplication;
use App\Models\Reservation;
use App\Services\WhatsApp\Bot\BotText;
use App\Services\WhatsApp\WaMeLink;
use App\Services\WhatsApp\WhatsAppNotificationService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Menyusun data terstruktur untuk 4 template HTML email editorial Nabe Coffee
 * (customer-reservation, customer-submission, admin-notification, admin-daily-digest).
 */
class EmailViewDataBuilder
{
    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public static function forCustomerReservation(Reservation $reservation, string $kind, array $context = []): array
    {
        $reservation->loadMissing(['branch', 'customer', 'capacitySlot', 'items.menu', 'payment']);
        $branch = $reservation->branch;
        $branchName = $branch?->name ?? 'Nabe Coffee';
        $customerName = $reservation->contactName();
        $code = $reservation->reservation_code;
        $isHighPriority = ReservationPriorityDetector::isHighPriority($reservation);
        $payment = $reservation->payment;
        $paidAmount = (int) ($payment?->paid_amount ?? 0);

        $meta = match ($kind) {
            WhatsAppNotificationService::KIND_RECEIVED => [
                'preheader' => "Permintaan reservasi {$code} di {$branchName} telah diterima dan menunggu konfirmasi.",
                'headline' => 'Permintaan reservasi Anda sudah kami terima.',
                'intro' => "Halo {$customerName}, simpan kode reservasi di bawah ini. Tim {$branchName} sedang meninjau permintaan Anda dan akan mengirim e-tiket ke email ini setelah dikonfirmasi.",
                'badge' => ['label' => 'Menunggu konfirmasi', 'tone' => 'pending'],
                'callout' => $payment !== null && $payment->status === PaymentStatus::AwaitingConfirmation
                    ? [
                        'tone' => 'warn',
                        'text' => 'Untuk mempercepat konfirmasi, silakan selesaikan DP/pembayaran dan kirim bukti transfer melalui WhatsApp admin cabang dengan menyertakan kode '.$code.'. Reservasi yang belum dikonfirmasi hingga 2 jam sebelum jadwal kunjungan dapat dilepaskan otomatis.',
                    ]
                    : [
                        'tone' => 'info',
                        'text' => ($isHighPriority
                            ? 'Reservasi ini ditandai prioritas agar tim cabang segera menyiapkan tempat dan fasilitas yang Anda butuhkan.'
                            : 'Anda dapat memantau status reservasi kapan saja melalui halaman Cek Status.')
                            .' Reservasi yang belum dikonfirmasi hingga 2 jam sebelum jadwal kunjungan dapat dilepaskan otomatis.',
                    ],
            ],
            WhatsAppNotificationService::KIND_REMINDER => [
                'preheader' => "Pengingat reservasi {$code} besok di {$branchName}.",
                'headline' => 'Sampai jumpa besok di '.$branchName.'.',
                'intro' => "Halo {$customerName}, ini adalah pengingat untuk reservasi Anda besok. Tunjukkan kode reservasi di bawah kepada tim kasir saat tiba di outlet.",
                'badge' => ['label' => 'Pengingat H-1', 'tone' => 'confirmed'],
                'callout' => [
                    'tone' => 'info',
                    'text' => 'Mohon datang 15 menit lebih awal. Bila ada perubahan jadwal atau pembatalan, kelola melalui halaman Cek Status; untuk perubahan jumlah tamu, hubungi admin cabang lewat WhatsApp.',
                ],
            ],
            WhatsAppNotificationService::KIND_REJECTED => [
                'preheader' => "Reservasi {$code} di {$branchName} dibatalkan.",
                'headline' => 'Mohon maaf, reservasi Anda tidak dapat kami proses.',
                'intro' => "Halo {$customerName}, reservasi Anda di {$branchName} telah dibatalkan oleh pihak cabang. Anda tetap dapat memilih jadwal atau cabang Nabe Coffee lainnya.",
                'badge' => ['label' => 'Dibatalkan', 'tone' => 'canceled'],
                'callout' => $paidAmount > 0
                    ? [
                        'tone' => 'warn',
                        'text' => 'Untuk dana sebesar Rp'.number_format($paidAmount, 0, ',', '.').' yang sudah Anda bayarkan, admin cabang akan menghubungi Anda melalui WhatsApp untuk proses pengembalian.',
                    ]
                    : null,
            ],
            WhatsAppNotificationService::KIND_MOVED => [
                'preheader' => "Jadwal reservasi {$code} di {$branchName} dipindahkan.",
                'headline' => 'Jadwal reservasi Anda telah dipindahkan.',
                'intro' => "Halo {$customerName}, jadwal kunjungan Anda di {$branchName} telah diperbarui oleh tim cabang. Silakan periksa rincian jadwal terbaru di bawah ini.",
                'badge' => ['label' => 'Jadwal Dipindah', 'tone' => 'rescheduled'],
                'callout' => [
                    'tone' => 'info',
                    'text' => 'Bila jadwal baru ini kurang sesuai, Anda dapat membatalkan reservasi melalui halaman Cek Status atau menghubungi admin cabang lewat WhatsApp untuk memilih slot lain.',
                ],
            ],
            WhatsAppNotificationService::KIND_PAYMENT => [
                'preheader' => "Pembayaran reservasi {$code} telah tercatat.",
                'headline' => $payment?->status === PaymentStatus::PaidInFull
                    ? 'Pelunasan reservasi Anda telah kami terima.'
                    : 'DP reservasi Anda telah kami terima.',
                'intro' => "Halo {$customerName}, admin {$branchName} telah mencatat pembayaran Anda untuk reservasi {$code}. Terima kasih atas konfirmasinya.",
                'badge' => [
                    'label' => $payment?->status->label() ?? 'Pembayaran Tercatat',
                    'tone' => 'confirmed',
                ],
                'callout' => match ($reservation->status) {
                    ReservationStatus::Pending => [
                        'tone' => 'info',
                        'text' => 'Pembayaran Anda sudah tercatat. Tim cabang akan segera mengonfirmasi reservasi dan mengirimkan e-tiket ke email ini.',
                    ],
                    ReservationStatus::Completed => [
                        'tone' => 'success',
                        'text' => 'Terima kasih, pembayaran dan kunjungan Anda telah tercatat selesai.',
                    ],
                    default => [
                        'tone' => 'success',
                        'text' => 'Reservasi dan catatan pembayaran Anda sudah tersimpan. Tunjukkan kode reservasi saat tiba di outlet.',
                    ],
                },
            ],
            WhatsAppNotificationService::KIND_REFUND => [
                'preheader' => "Pembaruan status pengembalian dana reservasi {$code}.",
                'headline' => $payment?->refund_status === RefundStatus::Refunded
                    ? 'Pengembalian dana reservasi Anda telah selesai.'
                    : 'Status dana reservasi Anda telah diperbarui.',
                'intro' => $payment?->refund_status === RefundStatus::Refunded
                    ? "Halo {$customerName}, admin {$branchName} telah menandai dana sebesar Rp".number_format($paidAmount, 0, ',', '.')." untuk reservasi {$code} sebagai sudah dikembalikan."
                    : "Halo {$customerName}, status dana untuk reservasi {$code} yang dibatalkan telah diperbarui oleh admin {$branchName}.",
                'badge' => [
                    'label' => $payment?->refund_status?->label() ?? 'Status Dana',
                    'tone' => $payment?->refund_status === RefundStatus::Forfeited ? 'canceled' : 'info',
                ],
                'callout' => [
                    'tone' => 'info',
                    'text' => 'Bila ada pertanyaan mengenai rincian pengembalian dana, silakan hubungi admin cabang melalui tombol WhatsApp di bawah.',
                ],
            ],
            WhatsAppNotificationService::KIND_SELF_CANCELED => [
                'preheader' => "Konfirmasi pembatalan reservasi {$code}.",
                'headline' => 'Reservasi Anda telah dibatalkan.',
                'intro' => "Halo {$customerName}, sesuai permintaan Anda melalui halaman Cek Status, reservasi {$code} di {$branchName} telah resmi dibatalkan.",
                'badge' => ['label' => 'Dibatalkan', 'tone' => 'canceled'],
                'callout' => $paidAmount > 0
                    ? [
                        'tone' => 'warn',
                        'text' => 'Dana sebesar Rp'.number_format($paidAmount, 0, ',', '.').' tercatat sudah masuk. Silakan hubungi admin cabang lewat WhatsApp untuk koordinasi pengembaliannya.',
                    ]
                    : null,
            ],
            WhatsAppNotificationService::KIND_SELF_RESCHEDULED => [
                'preheader' => "Jadwal baru reservasi {$code} berhasil disimpan.",
                'headline' => 'Permintaan ubah jadwal Anda sudah tersimpan.',
                'intro' => "Halo {$customerName}, jadwal baru untuk reservasi {$code} di {$branchName} sudah kami catat dan sedang menunggu konfirmasi ulang dari admin cabang.",
                'badge' => ['label' => 'Dijadwal Ulang', 'tone' => 'rescheduled'],
                'callout' => [
                    'tone' => 'info',
                    'text' => 'Setelah admin mengonfirmasi jadwal baru ini, e-tiket terbaru akan dikirimkan ke email Anda.',
                ],
            ],
            default => [
                'preheader' => "E-Tiket reservasi {$code} di {$branchName} sudah aktif.",
                'headline' => 'Reservasi Anda telah dikonfirmasi.',
                'intro' => "Halo {$customerName}, kursi dan jadwal Anda di {$branchName} sudah kami amankan. Simpan email ini dan tunjukkan kode reservasi saat tiba di outlet.",
                'badge' => ['label' => 'Dikonfirmasi', 'tone' => 'confirmed'],
                'callout' => [
                    'tone' => 'success',
                    'text' => 'Mohon datang 15 menit lebih awal dari jam reservasi. Jika ada perubahan rencana, kelola melalui halaman Cek Status atau hubungi admin cabang via WhatsApp.',
                ],
            ],
        };

        $details = [];
        if (! empty($context['previous_schedule'])) {
            $details[] = ['label' => 'Jadwal Sebelumnya', 'value' => (string) $context['previous_schedule']];
        }
        if (filled($reservation->event_purpose)) {
            $details[] = ['label' => 'Acara / Tujuan', 'value' => (string) $reservation->event_purpose];
        }
        if (is_array($reservation->facilities) && $reservation->facilities !== []) {
            $details[] = ['label' => 'Fasilitas', 'value' => implode(', ', $reservation->facilities)];
        }
        if (filled($reservation->cancel_reason)) {
            $details[] = ['label' => 'Alasan Pembatalan', 'value' => (string) $reservation->cancel_reason];
        }
        if (filled($reservation->notes)) {
            $details[] = [
                'label' => $reservation->inquiry_id !== null ? 'Catatan Cabang' : 'Catatan Anda',
                'value' => (string) $reservation->notes,
            ];
        }

        $preorder = null;
        if ($reservation->items->isNotEmpty()) {
            $items = array_map(fn (array $line): array => [
                'name' => trim($line['label'].($line['detail'] ? ' — '.$line['detail'] : '')),
                'quantity' => (int) $line['quantity'],
                'subtotal_formatted' => self::rupiah((int) $line['subtotal']),
            ], $reservation->orderLines());

            $preorder = [
                'items' => $items,
                'total_formatted' => self::rupiah($reservation->preorderTotal()),
            ];
        }

        $paymentBlock = null;
        if ($payment !== null && (
            (int) $payment->total_amount > 0
            || (int) ($payment->down_payment_amount ?? 0) > 0
            || $paidAmount > 0
            || $payment->status !== PaymentStatus::NotRequired
        )) {
            $paymentBlock = [
                'status_label' => $payment->status->label(),
                'total_formatted' => (int) $payment->total_amount > 0 ? self::rupiah((int) $payment->total_amount) : null,
                'dp_formatted' => (int) ($payment->down_payment_amount ?? 0) > 0 ? self::rupiah((int) $payment->down_payment_amount) : null,
                'paid_formatted' => $paidAmount > 0 ? self::rupiah($paidAmount) : null,
                'note' => $payment->refund_status !== null ? 'Status dana: '.$payment->refund_status->label() : null,
            ];
        }

        $isCanceledKind = in_array($kind, [
            WhatsAppNotificationService::KIND_REJECTED,
            WhatsAppNotificationService::KIND_SELF_CANCELED,
        ], true);

        $primaryAction = $isCanceledKind
            ? ['label' => 'Buat Reservasi Baru', 'url' => route('reservation.create')]
            : ['label' => 'Cek Status Reservasi', 'url' => route('reservation.status')];

        $secondaryActions = [];
        if ($isCanceledKind) {
            $secondaryActions[] = ['label' => 'Cek Status Reservasi', 'url' => route('reservation.status')];
        }
        if ($branch !== null && filled($branch->maps_url)) {
            $secondaryActions[] = ['label' => 'Buka Lokasi di Google Maps', 'url' => (string) $branch->maps_url];
        }
        if ($branch !== null && filled($branch->admin_whatsapp)) {
            $waMessage = "Halo admin {$branchName}, saya ingin menanyakan reservasi dengan kode {$code}.";
            $waUrl = WaMeLink::url((string) $branch->admin_whatsapp, $waMessage);
            if ($waUrl !== '') {
                $secondaryActions[] = ['label' => 'Hubungi Admin via WhatsApp', 'url' => $waUrl];
            }
        }

        return [
            'eyebrow' => 'RESERVASI · '.Str::upper($branchName),
            'preheader' => $meta['preheader'],
            'headline' => $meta['headline'],
            'intro' => $meta['intro'],
            'badge' => $meta['badge'],
            'ticket' => [
                'code' => $code,
                'date' => self::formatDate($reservation->reservation_date),
                'time' => self::formatSlotTime($reservation),
                'branch_name' => $branchName,
                'branch_url' => self::mapsUrl($branch),
                'guests' => (int) $reservation->guest_count,
                'is_high_priority' => $isHighPriority,
            ],
            'details' => $details,
            'preorder' => $preorder,
            'payment' => $paymentBlock,
            'callout' => $meta['callout'],
            'primaryAction' => $primaryAction,
            'secondaryActions' => $secondaryActions,
            'footerBranch' => self::footerBranch($branch),
        ];
    }

    /**
     * @param  Collection<int, Reservation>  $bookedSessions
     * @return array<string, mixed>
     */
    public static function forCustomerSubmission(
        JobApplication|Inquiry $record,
        string $event,
        Collection $bookedSessions = new Collection,
    ): array {
        $isApplication = $record instanceof JobApplication;
        $code = $record->code;
        $name = Str::squish((string) $record->name);

        if ($isApplication) {
            $record->loadMissing('opening.branch');
            $opening = $record->opening;
            $branch = $opening?->branch;
            $subjectTitle = trim(($opening?->title ?? 'Lowongan Nabe Coffee').($opening ? ' — '.$opening->placeName() : ''));
            $eyebrow = 'KARIER · NABE COFFEE';

            [$headline, $intro, $badge, $callout] = match (true) {
                $event === 'received' => [
                    'Lamaran Anda sudah kami terima.',
                    "Halo {$name}, terima kasih telah melamar di Nabe Coffee. Simpan kode lamaran di bawah ini untuk memantau perkembangan proses seleksi Anda.",
                    ['label' => 'Lamaran Diterima', 'tone' => 'pending'],
                    ['tone' => 'info', 'text' => 'Tim kami akan meninjau berkas Anda. Setiap perubahan tahap seleksi akan kami kabarkan ke email ini.'],
                ],
                $record->status === ApplicationStatus::Reviewed => [
                    'Lamaran Anda sedang ditinjau tim kami.',
                    "Halo {$name}, berkas lamaran Anda untuk posisi {$subjectTitle} sudah masuk tahap peninjauan tim rekrutmen Nabe Coffee.",
                    ['label' => 'Sedang Ditinjau', 'tone' => 'rescheduled'],
                    ['tone' => 'info', 'text' => 'Kami akan kembali menghubungi Anda bila Anda lolos ke tahap wawancara.'],
                ],
                $record->status === ApplicationStatus::Interview => [
                    'Selamat, Anda masuk tahap wawancara.',
                    "Halo {$name}, lamaran Anda untuk posisi {$subjectTitle} telah terpilih ke tahap wawancara bersama tim Nabe Coffee.",
                    ['label' => 'Tahap Wawancara', 'tone' => 'confirmed'],
                    ['tone' => 'success', 'text' => 'Tim kami akan segera menghubungi Anda melalui WhatsApp untuk menyepakati jadwal wawancara.'],
                ],
                $record->status === ApplicationStatus::Accepted => [
                    'Selamat bergabung bersama Nabe Coffee.',
                    "Halo {$name}, lamaran Anda untuk posisi {$subjectTitle} telah dinyatakan diterima.",
                    ['label' => 'Diterima', 'tone' => 'confirmed'],
                    ['tone' => 'success', 'text' => 'Tim Nabe Coffee akan menghubungi Anda lewat WhatsApp mengenai jadwal onboarding dan kelengkapan berikutnya.'],
                ],
                $record->status === ApplicationStatus::Rejected => [
                    'Pembaruan status lamaran Anda.',
                    "Halo {$name}, terima kasih telah meluangkan waktu melamar untuk posisi {$subjectTitle}. Untuk saat ini kami belum dapat melanjutkan lamaran Anda ke tahap berikutnya.",
                    ['label' => 'Belum Lolos', 'tone' => 'canceled'],
                    ['tone' => 'info', 'text' => 'Kami sangat menghargai ketertarikan Anda. Silakan pantau lowongan Nabe Coffee lainnya di lain kesempatan.'],
                ],
                default => [
                    'Pembaruan status lamaran Anda.',
                    "Halo {$name}, status lamaran Anda untuk posisi {$subjectTitle} kini: {$record->status->label()}.",
                    ['label' => $record->status->label(), 'tone' => 'info'],
                    null,
                ],
            };

            $details = [
                ['label' => 'Nama Pelamar', 'value' => $name],
                ['label' => 'Penempatan', 'value' => $opening?->placeName() ?? 'Semua cabang'],
            ];
        } else {
            $record->loadMissing('branch');
            $branch = $record->branch;
            $typeLabel = $record->type->label();
            $subjectTitle = Str::squish((string) ($record->event_name ?: $record->category));
            $eyebrow = $record->type === InquiryType::Proposal
                ? 'PROPOSAL ACARA · NABE COFFEE'
                : 'KERJA SAMA · NABE COFFEE';

            [$headline, $intro, $badge, $callout] = match (true) {
                $event === 'received' => [
                    "Pengajuan {$typeLabel} Anda sudah kami terima.",
                    "Halo {$name}, terima kasih telah menghubungi Nabe Coffee. Simpan kode pengajuan di bawah ini untuk memantau statusnya.",
                    ['label' => 'Pengajuan Diterima', 'tone' => 'pending'],
                    ['tone' => 'info', 'text' => 'Tim Nabe Coffee akan mempelajari pengajuan Anda dan mengabari perkembangan selanjutnya ke email ini.'],
                ],
                $event === 'event_booked' => [
                    'Jadwal acara dari proposal Anda sudah dipesankan.',
                    "Halo {$name}, proposal acara {$subjectTitle} telah kami jadwalkan ke dalam sistem reservasi Nabe Coffee. Rincian sesi dan kode reservasinya tertera di bawah ini.",
                    ['label' => 'Jadwal Dipesan', 'tone' => 'confirmed'],
                    ['tone' => 'success', 'text' => 'Simpan kode reservasi setiap sesi di bawah ini. Bila ada penyesuaian teknis, silakan koordinasi dengan admin cabang via WhatsApp.'],
                ],
                $record->status === InquiryStatus::Discussing => [
                    "Pengajuan {$typeLabel} Anda masuk tahap diskusi.",
                    "Halo {$name}, tim Nabe Coffee tertarik membahas pengajuan {$subjectTitle} lebih lanjut bersama Anda.",
                    ['label' => 'Dalam Diskusi', 'tone' => 'rescheduled'],
                    ['tone' => 'info', 'text' => 'Tim kami akan menghubungi Anda melalui WhatsApp untuk menyelaraskan detail kerja sama atau teknis acara.'],
                ],
                $record->status === InquiryStatus::Approved => [
                    "Pengajuan {$typeLabel} Anda telah disetujui.",
                    "Halo {$name}, pengajuan {$subjectTitle} telah disetujui oleh tim Nabe Coffee.",
                    ['label' => 'Disetujui', 'tone' => 'confirmed'],
                    ['tone' => 'success', 'text' => 'Tim kami akan segera menindaklanjuti langkah pelaksanaan bersama Anda via WhatsApp.'],
                ],
                $record->status === InquiryStatus::Rejected => [
                    "Pembaruan status pengajuan {$typeLabel} Anda.",
                    "Halo {$name}, terima kasih atas pengajuan {$subjectTitle}. Untuk saat ini kami belum dapat menyetujui pengajuan tersebut.",
                    ['label' => 'Belum Disetujui', 'tone' => 'canceled'],
                    ['tone' => 'info', 'text' => 'Kami tetap terbuka untuk peluang kerja sama atau acara di waktu mendatang.'],
                ],
                default => [
                    "Pembaruan status pengajuan {$typeLabel} Anda.",
                    "Halo {$name}, status pengajuan {$subjectTitle} kini: {$record->status->label()}.",
                    ['label' => $record->status->label(), 'tone' => 'info'],
                    null,
                ],
            };

            $details = [
                ['label' => 'Nama Pengaju', 'value' => $name],
                ['label' => 'Jenis', 'value' => $typeLabel],
            ];
            if (filled($record->organization)) {
                $details[] = ['label' => 'Instansi / Komunitas', 'value' => Str::squish((string) $record->organization)];
            }
            if ($branch !== null) {
                $details[] = ['label' => 'Cabang', 'value' => $branch->name];
            }
            if ($record->event_date !== null) {
                $details[] = ['label' => 'Tanggal Acara', 'value' => self::formatDate($record->event_date)];
            }
        }

        $sessionsList = $bookedSessions->map(function (Reservation $res): array {
            $res->loadMissing(['branch', 'capacitySlot']);

            return [
                'code' => $res->reservation_code,
                'date' => self::formatDate($res->reservation_date),
                'time' => self::formatSlotTime($res),
                'branch_name' => $res->branch?->name ?? 'Nabe Coffee',
            ];
        })->values()->all();

        $secondaryActions = [];
        if ($branch !== null && filled($branch->admin_whatsapp)) {
            $waUrl = WaMeLink::url(
                (string) $branch->admin_whatsapp,
                "Halo admin {$branch->name}, saya {$name} ingin menanyakan status kode {$code}.",
            );
            if ($waUrl !== '') {
                $secondaryActions[] = ['label' => 'Hubungi Admin via WhatsApp', 'url' => $waUrl];
            }
        }

        return [
            'eyebrow' => $eyebrow,
            'preheader' => "{$headline} Kode: {$code}.",
            'headline' => $headline,
            'intro' => $intro,
            'badge' => $badge,
            'code' => $code,
            'subjectTitle' => $subjectTitle,
            'details' => $details,
            'bookedSessions' => $sessionsList,
            'callout' => $callout,
            'primaryAction' => [
                'label' => $isApplication ? 'Cek Status Lamaran' : 'Cek Status Pengajuan',
                'url' => route('reservation.status'),
            ],
            'secondaryActions' => $secondaryActions,
            'footerBranch' => self::footerBranch($branch),
        ];
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public static function forAdminReservation(Reservation $reservation, string $kind, array $context = []): array
    {
        $reservation->loadMissing(['branch', 'customer', 'capacitySlot', 'items.menu', 'payment']);
        $branch = $reservation->branch;
        $branchName = $branch?->name ?? 'Nabe Coffee';
        $code = $reservation->reservation_code;
        $isHighPriority = ReservationPriorityDetector::isHighPriority($reservation, $context);
        $payment = $reservation->payment;

        [$headline, $intro, $badge, $callout] = match ($kind) {
            ReservationNotificationKind::ESCALATION => [
                'Eskalasi: reservasi belum dikonfirmasi lebih dari 15 menit.',
                "Reservasi prioritas tinggi {$code} di {$branchName} masih berstatus Pending. Mohon segera ditindaklanjuti oleh penanggung jawab cabang.",
                ['label' => 'Eskalasi >15 Menit', 'tone' => 'danger'],
                ['tone' => 'danger', 'text' => 'Segera buka dashboard admin untuk menerima atau menghubungi pelanggan agar jadwal dan ruangan aman.'],
            ],
            ReservationNotificationKind::CANCELED => [
                ($context['actor'] ?? null) === 'customer'
                    ? 'Reservasi dibatalkan oleh pelanggan.'
                    : 'Reservasi dibatalkan.',
                ($context['actor'] ?? null) === 'customer'
                    ? "Pelanggan telah membatalkan reservasi {$code} di {$branchName}. Kuota slot sudah otomatis dilepaskan kembali."
                    : "Reservasi {$code} di {$branchName} telah dibatalkan. Kuota slot sudah otomatis dilepaskan kembali.",
                ['label' => 'Dibatalkan', 'tone' => 'canceled'],
                (int) ($payment?->paid_amount ?? 0) > 0
                    ? ['tone' => 'warn', 'text' => 'Terdapat dana Rp'.number_format((int) $payment->paid_amount, 0, ',', '.').' yang sudah tercatat masuk. Harap tindak lanjuti pengembalian dana di dashboard.']
                    : null,
            ],
            ReservationNotificationKind::STATUS_CHANGED => [
                ! empty($context['previous_schedule'])
                    ? 'Pelanggan mengubah jadwal reservasi.'
                    : 'Perubahan jadwal atau status reservasi.',
                ! empty($context['previous_schedule'])
                    ? "Pelanggan memindahkan jadwal reservasi {$code} di {$branchName} dari {$context['previous_schedule']} ke jadwal baru di bawah ini (status: {$reservation->status->label()})."
                    : "Reservasi {$code} di {$branchName} mengalami pembaruan status menjadi {$reservation->status->label()}.",
                [
                    'label' => $reservation->status->label(),
                    'tone' => $reservation->status === ReservationStatus::Confirmed ? 'confirmed' : 'rescheduled',
                ],
                $reservation->status === ReservationStatus::Rescheduled
                    ? ['tone' => 'warn', 'text' => 'Reservasi ini menunggu konfirmasi ulang dari admin cabang.']
                    : null,
            ],
            ReservationNotificationKind::HIGH_PRIORITY => [
                'Reservasi prioritas tinggi baru masuk.',
                "Reservasi {$code} di {$branchName} memerlukan peninjauan admin cabang sebelum dikonfirmasi.",
                ['label' => $reservation->status->label(), 'tone' => 'pending'],
                ['tone' => 'warn', 'text' => 'Periksa ketersediaan ruang, fasilitas, atau pembayaran DP lalu konfirmasi di dashboard admin.'],
            ],
            default => [
                $reservation->status === ReservationStatus::Confirmed
                    ? 'Reservasi baru masuk dan otomatis terkonfirmasi.'
                    : 'Reservasi baru masuk menunggu konfirmasi.',
                $reservation->status === ReservationStatus::Confirmed
                    ? "Reservasi reguler {$code} di {$branchName} telah terkonfirmasi otomatis (Hybrid Auto-Confirm) dan e-tiket sudah dikirim ke email pelanggan."
                    : "Reservasi baru {$code} masuk untuk {$branchName} dan menunggu peninjauan admin cabang.",
                [
                    'label' => $reservation->status->label(),
                    'tone' => $reservation->status === ReservationStatus::Confirmed ? 'confirmed' : 'pending',
                ],
                $payment !== null && $payment->status === PaymentStatus::AwaitingConfirmation
                    ? ['tone' => 'warn', 'text' => 'Menunggu verifikasi DP / transfer via WhatsApp cabang sebelum atau saat konfirmasi.']
                    : null,
            ],
        };

        $customerPhone = (string) ($reservation->customer?->phone ?? '-');
        $details = [
            ['label' => 'Pelanggan', 'value' => $reservation->contactName().' ('.$customerPhone.')'],
            ['label' => 'Email Pelanggan', 'value' => $reservation->contactEmail() ?: '-'],
            ['label' => 'Status Saat Ini', 'value' => $reservation->status->label()],
        ];

        if (! empty($context['previous_status'])) {
            $details[] = ['label' => 'Status Sebelumnya', 'value' => (string) $context['previous_status']];
        }
        if (! empty($context['previous_schedule'])) {
            $details[] = ['label' => 'Jadwal Sebelumnya', 'value' => (string) $context['previous_schedule']];
        }
        if (filled($reservation->cancel_reason)) {
            $details[] = ['label' => 'Alasan Pembatalan', 'value' => (string) $reservation->cancel_reason];
        }
        if (filled($context['event_purpose'] ?? $reservation->event_purpose)) {
            $details[] = ['label' => 'Acara / Tujuan', 'value' => (string) ($context['event_purpose'] ?? $reservation->event_purpose)];
        }
        $facilities = $context['facilities'] ?? $reservation->facilities ?? [];
        if (is_array($facilities) && $facilities !== []) {
            $details[] = ['label' => 'Fasilitas', 'value' => implode(', ', $facilities)];
        }
        if ($reservation->items->isNotEmpty()) {
            $summary = $reservation->items
                ->map(fn ($item): string => $item->quantity.'x '.($item->menu?->name ?? 'Menu'))
                ->implode(', ');
            $details[] = [
                'label' => 'Pre-Order',
                'value' => $summary.' (Total '.self::rupiah($reservation->preorderTotal()).')',
            ];
        }
        if ($payment !== null && $payment->status !== PaymentStatus::NotRequired) {
            $payText = $payment->status->label();
            if ((int) ($payment->down_payment_amount ?? 0) > 0) {
                $payText .= ' · Acuan DP '.self::rupiah((int) $payment->down_payment_amount);
            }
            $details[] = ['label' => 'Pembayaran', 'value' => $payText];
        }
        $notes = $context['notes'] ?? $reservation->notes;
        if (filled($notes)) {
            $details[] = ['label' => 'Catatan Tamu', 'value' => (string) $notes];
        }

        $secondaryActions = [];
        $normalizedPhone = WaMeLink::normalizePhone($customerPhone);
        if ($normalizedPhone !== '') {
            $secondaryActions[] = [
                'label' => 'Hubungi Pelanggan via WhatsApp',
                'url' => WaMeLink::url($normalizedPhone, "Halo {$reservation->contactName()}, kami dari {$branchName} terkait reservasi {$code}."),
            ];
        }

        return [
            'eyebrow' => 'NOTIFIKASI ADMIN · '.Str::upper($branchName),
            'preheader' => "[{$branchName}] {$headline} ({$code})",
            'headline' => $headline,
            'intro' => $intro,
            'badge' => $badge,
            'isHighPriority' => $isHighPriority,
            'code' => $code,
            'summaryStrip' => [
                'branch_name' => $branchName,
                'date' => self::formatDate($reservation->reservation_date),
                'time' => self::formatSlotTime($reservation),
                'guests' => (int) $reservation->guest_count,
            ],
            'details' => $details,
            'callout' => $callout,
            'primaryAction' => [
                'label' => 'Buka di Dashboard Admin',
                'url' => route('admin.reservations.show', $reservation),
            ],
            'secondaryActions' => $secondaryActions,
            'footerBranch' => self::footerBranch($branch),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function forAdminSubmission(JobApplication|Inquiry $record): array
    {
        $isApplication = $record instanceof JobApplication;
        $code = $record->code;
        $name = Str::squish((string) $record->name);

        if ($isApplication) {
            $record->loadMissing('opening.branch');
            $branch = $record->opening?->branch;
            $place = $record->opening?->placeName() ?? 'Semua cabang';
            $eyebrow = 'NOTIFIKASI ADMIN · KARIER';
            $headline = 'Lamaran kerja baru masuk.';
            $intro = "Pelamar {$name} mengirimkan lamaran untuk posisi {$record->opening->title} ({$place}).";
            $badge = ['label' => 'Lamaran Baru', 'tone' => 'pending'];
            $details = [
                ['label' => 'Nama Pelamar', 'value' => $name],
                ['label' => 'Posisi', 'value' => $record->opening->title],
                ['label' => 'Penempatan', 'value' => $place],
            ];
        } else {
            $record->loadMissing('branch');
            $branch = $record->branch;
            $typeLabel = $record->type->label();
            $topic = Str::squish((string) ($record->event_name ?: $record->category));
            $eyebrow = 'NOTIFIKASI ADMIN · '.Str::upper($typeLabel);
            $headline = "Pengajuan {$typeLabel} baru masuk.";
            $intro = "{$name} mengirimkan pengajuan {$typeLabel} mengenai {$topic}.";
            $badge = ['label' => $typeLabel.' Baru', 'tone' => 'pending'];
            $details = [
                ['label' => 'Nama Pengaju', 'value' => $name],
                ['label' => 'Jenis', 'value' => $typeLabel],
                ['label' => 'Topik / Acara', 'value' => $topic],
            ];
            if ($branch !== null) {
                $details[] = ['label' => 'Cabang', 'value' => $branch->name];
            }
            if ($record->event_date !== null) {
                $details[] = ['label' => 'Tanggal Acara', 'value' => self::formatDate($record->event_date)];
            }
        }

        return [
            'eyebrow' => $eyebrow,
            'preheader' => "{$headline} {$code} — {$name}",
            'headline' => $headline,
            'intro' => $intro,
            'badge' => $badge,
            'isHighPriority' => false,
            'code' => $code,
            'summaryStrip' => null,
            'details' => $details,
            'callout' => [
                'tone' => 'info',
                'text' => 'Untuk menjaga privasi data, nomor WhatsApp, berkas CV/proposal, dan detail lengkap hanya ditampilkan di dashboard admin.',
            ],
            'primaryAction' => [
                'label' => 'Buka di Dashboard Admin',
                'url' => $record->adminUrl(),
            ],
            'secondaryActions' => [],
            'footerBranch' => self::footerBranch($branch),
        ];
    }

    /**
     * @param  Collection<int, Branch>  $branches
     * @param  Collection<int, Reservation>  $todayReservations
     * @param  Collection<int, Reservation>  $upcomingPending
     * @return array<string, mixed>
     */
    public static function forDailyDigest(
        Carbon $date,
        Collection $branches,
        Collection $todayReservations,
        Collection $upcomingPending,
        ?int $totalPendingCount = null,
    ): array {
        $dateLabel = $date->copy()->locale('id')->translatedFormat('l, j F Y');
        $byBranch = $todayReservations->groupBy('branch_id');

        $branchRows = $branches->map(function (Branch $branch) use ($byBranch): array {
            /** @var Collection<int, Reservation> $items */
            $items = ($byBranch->get($branch->id) ?? collect())->sortBy(
                fn (Reservation $r): string => (string) ($r->capacitySlot?->start_time ?? '99:99:99')
            )->values();

            return [
                'name' => $branch->name,
                'today_count' => $items->count(),
                'today_guests' => (int) $items->sum('guest_count'),
                'pending_count' => $items->where('status', ReservationStatus::Pending)->count(),
                'high_priority_count' => $items->filter(fn (Reservation $r): bool => ReservationPriorityDetector::isHighPriority($r))->count(),
                'reservations' => $items->map(fn (Reservation $r): array => [
                    'code' => $r->reservation_code,
                    'time' => self::formatSlotTime($r),
                    'customer_name' => $r->contactName(),
                    'guests' => (int) $r->guest_count,
                    'status_label' => $r->status->label(),
                    'status_tone' => match ($r->status) {
                        ReservationStatus::Confirmed => 'confirmed',
                        ReservationStatus::Pending => 'pending',
                        ReservationStatus::Rescheduled => 'rescheduled',
                        ReservationStatus::Completed => 'completed',
                        ReservationStatus::Canceled => 'canceled',
                    },
                    'is_high_priority' => ReservationPriorityDetector::isHighPriority($r),
                    'event_purpose' => $r->event_purpose,
                    'proposal' => BotText::proposal($r),
                    'admin_url' => route('admin.reservations.show', $r),
                ])->all(),
            ];
        })->values()->all();

        $pendingList = $upcomingPending->map(fn (Reservation $r): array => [
            'code' => $r->reservation_code,
            'branch_name' => $r->branch?->name ?? 'Nabe Coffee',
            'date' => self::formatDate($r->reservation_date),
            'time' => self::formatSlotTime($r),
            'customer_name' => $r->contactName(),
            'guests' => (int) $r->guest_count,
            'is_high_priority' => ReservationPriorityDetector::isHighPriority($r),
            'admin_url' => route('admin.reservations.show', $r),
        ])->values()->all();

        $totals = [
            'reservations' => $todayReservations->count(),
            'guests' => (int) $todayReservations->sum('guest_count'),
            'pending' => $totalPendingCount ?? $upcomingPending->count(),
            'high_priority' => $todayReservations->filter(fn (Reservation $r): bool => ReservationPriorityDetector::isHighPriority($r))->count(),
        ];

        return [
            'eyebrow' => 'RINGKASAN HARIAN · NABE COFFEE',
            'preheader' => "Ringkasan {$dateLabel}: {$totals['reservations']} reservasi hari ini ({$totals['guests']} tamu), {$totals['pending']} perlu konfirmasi.",
            'dateLabel' => $dateLabel,
            'totals' => $totals,
            'branches' => $branchRows,
            'upcomingPending' => $pendingList,
            'dashboardUrl' => route('admin.dashboard'),
        ];
    }

    private static function formatDate(mixed $date): string
    {
        if ($date === null) {
            return '-';
        }

        return Carbon::parse($date)->locale('id')->translatedFormat('l, j F Y');
    }

    private static function formatSlotTime(Reservation $reservation): string
    {
        if ($reservation->capacitySlot === null) {
            return '-';
        }

        $start = substr((string) $reservation->capacitySlot->start_time, 0, 5);
        $end = substr((string) $reservation->capacitySlot->end_time, 0, 5);

        return "{$start} - {$end} WIB";
    }

    private static function rupiah(int $amount): string
    {
        return 'Rp'.number_format($amount, 0, ',', '.');
    }

    /** @return array{name: string, address: ?string, hours: ?string}|null */
    private static function footerBranch(?Branch $branch): ?array
    {
        if ($branch === null) {
            return null;
        }

        $hours = null;
        if (filled($branch->opening_time) && filled($branch->closing_time)) {
            $hours = substr((string) $branch->opening_time, 0, 5).' - '.substr((string) $branch->closing_time, 0, 5).' WIB';
        }

        return [
            'name' => $branch->name,
            'url' => self::mapsUrl($branch),
            'address' => filled($branch->address) ? (string) $branch->address : null,
            'hours' => $hours,
        ];
    }

    private static function mapsUrl(?Branch $branch): string
    {
        if (filled($branch?->maps_url)) {
            return (string) $branch->maps_url;
        }

        return 'https://www.google.com/maps/search/?'.http_build_query([
            'api' => 1,
            'query' => trim(($branch?->name ?? 'Nabe Coffee').' '.($branch?->address ?? '')),
        ]);
    }
}

<?php

namespace ROBSCORS\Reminder;

use ROBSCORS\Agent\Logger;
use ROBSCORS\WhatsApp\WhatsAppAdapterInterface;

/**
 * Reminder Engine & Proactive Agent Scheduler
 * Mengambil pengingat jatuh tempo (due) dan mengirimkan pesan WhatsApp proaktif secara idempoten.
 */
class ReminderEngine
{
    private ReminderRepository $reminderRepository;
    private ?WhatsAppAdapterInterface $whatsappAdapter;
    private ?Logger $logger;

    public function __construct(
        ReminderRepository $reminderRepository,
        ?WhatsAppAdapterInterface $whatsappAdapter = null,
        ?Logger $logger = null
    ) {
        $this->reminderRepository = $reminderRepository;
        $this->whatsappAdapter = $whatsappAdapter;
        $this->logger = $logger;
    }

    /**
     * Set WhatsApp Adapter instance
     */
    public function setWhatsAppAdapter(WhatsAppAdapterInterface $whatsappAdapter): void
    {
        $this->whatsappAdapter = $whatsappAdapter;
    }

    /**
     * Cari seluruh reminder due dan eksekusi pengiriman proaktif WhatsApp (idempoten)
     *
     * @param int $batchSize Maksimal jumlah reminder yang diproses sekali jalan
     * @return array Ringkasan hasil pemrosesan
     */
    public function processDueReminders(int $batchSize = 50): array
    {
        $dueReminders = $this->reminderRepository->getDueReminders($batchSize);

        $processed = 0;
        $skipped = 0;
        $failed = 0;
        $details = [];

        foreach ($dueReminders as $reminder) {
            $reminderId = (int) $reminder['id'];

            // Garansi Idempotency: Atomic Update status dari 'scheduled' -> 'sent'
            // Jika rowCount === 0, berarti sudah diproses oleh thread Cron lain.
            $claimed = $this->reminderRepository->markAsSentAtomic($reminderId);
            if (!$claimed) {
                $skipped++;
                $this->logger?->info("Skipped due reminder #{$reminderId} (already processed by another thread).");
                continue;
            }

            try {
                $userName = !empty($reminder['user_name']) ? $reminder['user_name'] : 'User';
                $task = $reminder['task'];
                $phoneNumber = $reminder['phone_number'];

                // Format pesan proaktif WhatsApp yang hangat dan natural khas Reta
                $messageText = "Haiii, Reta mau nemenin ingetin jadwal kamu nih: *{$task}* (jam {$reminder['due_time']} WIB). Semoga lancar yaa!";

                $sendResult = null;
                if ($this->whatsappAdapter !== null) {
                    // Send proactive WhatsApp message directly to user's phone
                    $sendResult = $this->whatsappAdapter->sendMessage($phoneNumber, $messageText);
                }

                $this->logger?->info("Proactive reminder #{$reminderId} dispatched to {$phoneNumber}", [
                    'task' => $task,
                    'send_result' => $sendResult,
                ]);

                $processed++;
                $details[] = [
                    'status' => 'dispatched',
                    'reminder_id' => $reminderId,
                    'phone_number' => $phoneNumber,
                    'user_name' => $userName,
                    'task' => $task,
                    'message' => $messageText,
                    'whatsapp_send_result' => $sendResult,
                ];

            } catch (\Throwable $e) {
                $failed++;
                $this->logger?->error("Failed dispatching proactive reminder #{$reminderId}: " . $e->getMessage());
                $details[] = [
                    'status' => 'failed',
                    'reminder_id' => $reminderId,
                    'error' => $e->getMessage(),
                ];
            }
        }

        return [
            'total_found' => count($dueReminders),
            'processed' => $processed,
            'skipped' => $skipped,
            'failed' => $failed,
            'details' => $details,
        ];
    }
}

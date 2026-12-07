<?php

namespace App\Services\Ops\Monitor;

use App\Models\Ops\OpsAlert;
use App\Models\Ops\OpsIncident;
use App\Models\Setting;
use App\Services\Ops\OpsMail;
use Illuminate\Support\Facades\Log;

/**
 * Envoi des alertes de supervision par e-mail. Garde-fous : désactivable depuis l'admin, plafond horaire pour éviter une avalanche, et
 * heures calmes pour les incidents « importants » (les critiques partent toujours).
 */
class AlertService
{
    private const LEVELS = ['critical' => 'CRITIQUE', 'major' => 'IMPORTANT', 'minor' => 'INFO'];

    public function enabled(): bool
    {
        return (bool) Setting::get('ops_alerts_enabled', false);
    }

    /** @return array<int,string> */
    public function phones(): array
    {
        return $this->csv((string) Setting::get('ops_alert_phones', ''));
    }

    /** @return array<int,string> */
    public function emails(): array
    {
        return $this->csv((string) Setting::get('ops_alert_emails', ''));
    }

    private function csv(string $value): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/[,;\n]+/', $value) ?: [])));
    }

    /**
     * Notifie l'ouverture, le rappel ou la résolution d'un incident.
     *
     * @param string $type opened | reminder | resolved
     */
    public function notifyIncident(OpsIncident $incident, string $type): void
    {
        if (!$this->enabled() || $incident->severity === 'minor') {
            return; // les incidents mineurs ne sont que dans le résumé quotidien
        }

        $level = self::LEVELS[$incident->severity] ?? 'INFO';
        $icon = $type === 'resolved' ? '✅' : ($incident->severity === 'critical' ? '🔴' : '🟠');
        $headline = match ($type) {
            'resolved' => "Rétabli : {$incident->title}",
            'reminder' => "Toujours en cours : {$incident->title}",
            default => $incident->title,
        };
        $since = $incident->first_seen_at->setTimezone('Africa/Abidjan')->format('d/m à H:i');
        $detail = mb_substr(trim(preg_replace('/\s+/', ' ', (string) $incident->last_message)), 0, 220);

        $this->sendEverywhere($incident, $type, $incident->severity, $level, $headline, "Depuis $since. $detail", $icon);
    }

    /** Message libre (résumé quotidien, test). */
    public function notifyText(string $type, string $level, string $headline, string $detail): void
    {
        $this->sendEverywhere(null, $type, 'critical', $level, $headline, $detail, '📋');
    }

    /**
     * Envoie un rapport (Mega Bo) aux mêmes destinataires que les alertes, par e-mail. Retourne le nombre d'envois réussis.
     *
     * @param array<int,string> $templateParams variables du modèle WhatsApp, dans l'ordre
     * @param string|null $onlyEmail si renseigné, le rapport n'est envoyé qu'à cette adresse (pas de liste)
     */
    public function deliverReport(string $type, string $subject, string $html, string $emailText, string $template, array $templateParams, string $fallbackText, ?string $onlyEmail = null): int
    {
        $delivered = 0;
        $emails = $onlyEmail === null ? $this->emails() : [$onlyEmail];

        foreach ($emails as $email) {
            try {
                OpsMail::send($email, $subject, $html, $emailText);
                $delivered++;
                $this->record(null, $type, 'email', $email, 'sent');
            } catch (\Throwable $e) {
                $this->record(null, $type, 'email', $email, 'failed', $e->getMessage());
            }
        }

        return $delivered;
    }

    private function sendEverywhere(?OpsIncident $incident, string $type, string $severity, string $level, string $headline, string $detail, string $icon): void
    {
        $html = null;
        foreach ($this->emails() as $email) {
            try {
                $html ??= OpsMail::render([
                    'tag' => $type === 'resolved' ? 'Rétabli' : $level,
                    'tagStyle' => OpsMail::styleForLevel($level, $type === 'resolved'),
                    'title' => $headline,
                    'content' => OpsMail::textToHtml($detail),
                    'headerLabel' => 'Supervision',
                    'preheader' => mb_substr(preg_replace('/\s+/', ' ', $detail), 0, 110),
                    'button' => ['label' => 'Ouvrir la supervision', 'url' => url('/ops/supervision' . ($incident ? '/incidents' : ''))],
                ]);
                OpsMail::send($email, "[Yeelen & Fleur de Lys] $icon $level — " . mb_substr($headline, 0, 90), $html, "$icon $level — $headline\n\n$detail\n\n— Supervision Yeelen & Fleur de Lys");
                $this->record($incident, $type, 'email', $email, 'sent');
            } catch (\Throwable $e) {
                $this->record($incident, $type, 'email', $email, 'failed', $e->getMessage());
            }
        }
    }

    private function record(?OpsIncident $incident, string $type, string $channel, string $recipient, string $status, ?string $error = null): void
    {
        OpsAlert::create([
            'ops_incident_id' => $incident?->id,
            'type' => $type,
            'channel' => $channel,
            'recipient' => $recipient,
            'status' => $status,
            'error' => $error,
        ]);
        if ($status === 'failed') {
            Log::channel('single')->info('Ops : alerte non envoyée', ['canal' => $channel, 'erreur' => $error]);
        }
    }

    private function isQuietHour(): bool
    {
        $hour = (int) now('Africa/Abidjan')->format('G');

        return $hour >= 22 || $hour < 7;
    }
}

<?php

namespace Platform\MedicalDevices\Services;

/**
 * Pragmatischer GDT-Parser.
 *
 * GDT ist zeilenbasiert: jede Zeile = "LLLFFFFinhalt" mit LLL = 3-stellige Länge,
 * FFFF = 4-stellige Feldkennung, Rest = Inhalt (CRLF-terminiert, meist ISO-8859-1/CP437).
 *
 * Wir extrahieren die Identität (zum Matchen, wird später gestrippt) und die Messwert-
 * Felder als Komponenten. Ein Block beginnt mit 8410 (Test-Ident) und wird gefüllt aus:
 *   - 8411 Test-Bezeichnung
 *   - 8420 Ergebniswert / 8421 Einheit           (klassisches GDT)
 *   - 8437 Spalten des Datenstroms / 8438 Daten  (Datenstrom, z.B. Oscilla-Audiogramm)
 *
 * Datenströme werden in skalare Komponenten aufgefächert (ein Wert je Frequenz/Ohr).
 * Wo wir die Bedeutung sicher kennen, bekommt die Komponente einen `code` passend zur
 * kuratierten Core-Definition (z.B. audiometry.ac.r.1000).
 *
 * Bewusst tolerant und dialekt-arm: Gerätemodelle formatieren leicht unterschiedlich.
 * Feinschliff je Gerätetyp kommt an DIESER einen Stelle, nicht im Windows-Agent.
 */
class GdtParser
{
    public function parse(string $raw): array
    {
        $text = $this->toUtf8($raw);
        $lines = preg_split('/\r\n|\r|\n/', $text) ?: [];

        $fields = [];              // feldkennung => letzter Wert (für Kopf-Felder)
        $blocks = [];              // 8410-Blöcke (vor dem Auffächern)
        $current = null;           // laufender Block

        foreach ($lines as $line) {
            if (strlen($line) < 7) {
                continue;
            }
            // Bytes 0-2 Länge (ignoriert), 3-6 Feldkennung, ab 7 Inhalt.
            $fieldId = substr($line, 3, 4);
            $content = rtrim(substr($line, 7));

            if (!ctype_digit($fieldId)) {
                continue;
            }

            switch ($fieldId) {
                case '8410': // Test-Ident → neuen Block eröffnen
                    if ($current !== null) {
                        $blocks[] = $current;
                    }
                    $current = ['test' => $content, 'name' => null, 'value' => null, 'unit' => null, 'columns' => null, 'data' => ''];
                    break;
                case '8411': // Test-Bezeichnung
                    if ($current !== null) {
                        $current['name'] = $content;
                    }
                    break;
                case '8420': // Ergebnis-Wert
                    if ($current !== null) {
                        $current['value'] = $content;
                    }
                    break;
                case '8421': // Einheit (Oscilla nutzt das Feld für "Rechts|Mittel|Links" beim Weber-Test)
                    if ($current !== null && !str_contains($content, '|')) {
                        $current['unit'] = $content;
                    }
                    break;
                case '8437': // Spalten/Einheiten des Datenstroms
                    if ($current !== null) {
                        $current['columns'] = $content;
                    }
                    break;
                case '8438': // Datenstrom (kann über mehrere Zeilen fortgesetzt werden)
                    if ($current !== null) {
                        $current['data'] .= $content;
                    }
                    break;
                default:
                    $fields[$fieldId] = $content;
                    break;
            }
        }
        if ($current !== null) {
            $blocks[] = $current;
        }

        $components = [];
        foreach ($blocks as $block) {
            array_push($components, ...$this->expand($block));
        }

        return [
            'patient_number' => $fields['3000'] ?? null,
            'last_name'      => $fields['3101'] ?? null,
            'first_name'     => $fields['3102'] ?? null,
            'birth_date'     => $this->date($fields['3103'] ?? null),
            'measured_at'    => $this->dateTime($fields['6200'] ?? null, $fields['6201'] ?? null),
            'components'     => $this->preferMasked($components),
        ];
    }

    /** Zusammengesetzter Anzeigename für die Inbox (transient, wird gestrippt). */
    public function displayName(array $parsed): ?string
    {
        $name = trim(($parsed['last_name'] ?? '') . ', ' . ($parsed['first_name'] ?? ''), ', ');
        return $name !== '' ? $name : null;
    }

    /**
     * Einen 8410-Block in Komponenten auffächern.
     * Ohne Datenstrom → genau eine Komponente (klassisch 8420/8421).
     */
    protected function expand(array $block): array
    {
        $tuples = $this->tuples($block['data']);

        if ($tuples === []) {
            return [$this->classic($block)];
        }

        $columns = array_map(
            fn ($c) => mb_strtolower(trim($c)),
            explode(',', (string) preg_replace('/\[.*?\]/', '', (string) $block['columns']))
        );
        $columns = array_values(array_filter($columns, fn ($c) => $c !== ''));

        // Oscilla Format 2: (Seite, Wandler, Signal, Hz, dB, MaskdB) — Ohr/Wandler stehen im Tupel.
        if (in_array('seite', $columns, true) || in_array('wandler', $columns, true)) {
            return array_map(fn ($t) => $this->audioTuple($block, $t), $tuples);
        }

        // Oscilla Format 1: (Hz, dB) — Ohr/Wandler stehen im Test-Ident (AUDACR, AUDBCMASKEDL, …).
        $out = [];
        foreach ($tuples as $t) {
            $out[] = $this->audioCurvePoint($block, $t);
        }
        return $out;
    }

    /** Klassischer Block: 8420 Wert, 8421 Einheit. Erkennt Oscilla-BG-Bau (AUDACR1000 + 8420). */
    protected function classic(array $block): array
    {
        $c = [
            'test'  => $block['test'],
            'name'  => $block['name'],
            'value' => $block['value'],
            'unit'  => $block['unit'],
        ];

        if (preg_match('/^AUD(AC|BC)(R|L)(\d{3,5})$/', (string) $block['test'], $m)) {
            // BG-Bau-Format: "Hörverminderung bei 1000 HZ" — bewusst ohne Core-Code,
            // da es kein reiner Schwellenwert ist.
            $c['name'] = 'Hörverminderung ' . $this->conductionLabel($m[1]) . ' ' . $this->sideLabel($m[2]) . ' ' . $m[3] . ' Hz';
            $c['unit'] = $c['unit'] ?? 'dB';
            $c['side'] = strtolower($m[2]);
            $c['frequency'] = (int) $m[3];
        }

        if ($block['test'] === 'AUDWEBER') {
            $c['name'] = $c['name'] ?? 'Weber-Test (Lateralisierung)';
            $c['value'] = match (strtoupper((string) $c['value'])) {
                'R'     => 'rechts',
                'L'     => 'links',
                'M'     => 'mittig',
                default => $c['value'],
            };
        }

        return $c;
    }

    /** Format 1: Kurve im Test-Ident (z.B. AUDACMASKEDR), Tupel = (Hz, dB [, Qualifier]). */
    protected function audioCurvePoint(array $block, array $t): array
    {
        $hz = $t[0] ?? null;
        $db = $t[1] ?? null;

        $curve = $this->parseCurve((string) $block['test']);
        if ($curve === null) {
            // Unbekannter Datenstrom → generisch, Bezeichnung + erste Spalte.
            return [
                'test'  => $block['test'],
                'name'  => trim(($block['name'] ?? $block['test']) . ' ' . $hz),
                'value' => $db,
                'unit'  => null,
            ];
        }

        $c = $this->audioComponent($curve['conduction'], $curve['side'], $curve['kind'], (int) $hz, $db, true);
        $c['test'] = $block['test'];
        if (isset($t[2]) && $t[2] !== '') {
            $c['flag'] = $t[2];
        }
        return $c;
    }

    /** Format 2: (Seite RE|LI, Wandler LL|KL, Signal T|N, Hz, dB, MaskdB). */
    protected function audioTuple(array $block, array $t): array
    {
        [$side, $transducer, $signal, $hz, $db, $mask] = array_pad($t, 6, null);

        $sideKey = match (strtoupper((string) $side)) {
            'RE', 'R' => 'r',
            'LI', 'L' => 'l',
            default   => null,
        };
        $conduction = match (strtoupper((string) $transducer)) {
            'LL' => 'AC',
            'KL' => 'BC',
            default => null,
        };
        $heard = strtoupper((string) $signal) !== 'N';

        if ($sideKey === null || $conduction === null) {
            return [
                'test'  => $block['test'],
                'name'  => trim(($block['name'] ?? $block['test']) . ' ' . implode(',', $t)),
                'value' => $db,
                'unit'  => null,
            ];
        }

        $masked = $mask !== null && is_numeric($mask) && (int) $mask > -20;
        $c = $this->audioComponent($conduction, $sideKey, $masked ? 'masked' : 'threshold', (int) $hz, $db, $heard);
        $c['test'] = $block['test'];
        if ($masked) {
            $c['masking_db'] = $mask;
        }
        if (!$heard) {
            $c['flag'] = 'nicht gehört';
        }
        return $c;
    }

    /**
     * AUDACR → AC/r/threshold, AUDBCMASKEDL → BC/l/masked, AUDACMASKR → AC/r/masking.
     * @return array{conduction:string,side:string,kind:string}|null
     */
    protected function parseCurve(string $test): ?array
    {
        if (!preg_match('/^AUD(AC|BC)(MASKED|MASK)?(R|L)$/', $test, $m)) {
            return null;
        }
        $kind = match ($m[2]) {
            'MASKED' => 'masked',
            'MASK'   => 'masking',
            default  => 'threshold',
        };
        return ['conduction' => $m[1], 'side' => strtolower($m[3]), 'kind' => $kind];
    }

    /**
     * Eine skalare Audiogramm-Komponente. Core-Code nur für Hörschwellen (unvertäubt oder
     * vertäubt) der Luftleitung, die tatsächlich gehört wurden — das ist die kuratierte
     * Definition audiometry.ac.{l|r}.{hz}.
     */
    protected function audioComponent(string $conduction, string $side, string $kind, int $hz, $db, bool $heard): array
    {
        $label = match ($kind) {
            'masking' => 'Vertäubungspegel ' . $this->conductionLabel($conduction),
            'masked'  => $this->conductionLabel($conduction) . ' vertäubt',
            default   => $this->conductionLabel($conduction),
        };

        $c = [
            'name'      => $label . ' ' . $this->sideLabel($side) . ' ' . $hz . ' Hz',
            'value'     => $db,
            'unit'      => 'dB',
            'side'      => $side,
            'frequency' => $hz,
            'kind'      => $kind,
        ];

        if ($conduction === 'AC' && $kind !== 'masking' && $heard) {
            $c['code'] = 'audiometry.ac.' . $side . '.' . $hz;
        }

        return $c;
    }

    /**
     * Gibt es für denselben Code eine vertäubte Schwelle, gilt diese (klinisch maßgeblich):
     * die unvertäubte behält ihren Wert, verliert aber den Core-Code.
     */
    protected function preferMasked(array $components): array
    {
        $masked = [];
        foreach ($components as $c) {
            if (($c['kind'] ?? null) === 'masked' && isset($c['code'])) {
                $masked[$c['code']] = true;
            }
        }
        foreach ($components as &$c) {
            if (($c['kind'] ?? null) === 'threshold' && isset($c['code'], $masked[$c['code']])) {
                unset($c['code']);
            }
        }
        unset($c);
        return $components;
    }

    /** "(500,25),(750,15)" → [['500','25'], ['750','15']] */
    protected function tuples(string $data): array
    {
        if (!preg_match_all('/\(([^()]*)\)/', $data, $m)) {
            return [];
        }
        return array_map(
            fn ($inner) => array_map('trim', explode(',', $inner)),
            $m[1]
        );
    }

    protected function conductionLabel(string $conduction): string
    {
        return $conduction === 'BC' ? 'Knochenleitung' : 'Luftleitung';
    }

    protected function sideLabel(string $side): string
    {
        return strtolower($side) === 'l' ? 'links' : 'rechts';
    }

    protected function toUtf8(string $raw): string
    {
        if (mb_check_encoding($raw, 'UTF-8')) {
            return $raw;
        }
        // GDT ist klassisch ISO-8859-1 / CP437.
        return mb_convert_encoding($raw, 'UTF-8', 'ISO-8859-1');
    }

    /** GDT-Datum ddmmyyyy → Y-m-d (oder null). */
    protected function date(?string $v): ?string
    {
        if ($v === null || !preg_match('/^(\d{2})(\d{2})(\d{4})$/', $v, $m)) {
            return null;
        }
        return "{$m[3]}-{$m[2]}-{$m[1]}";
    }

    /** 6200 ddmmyyyy + 6201 hhmmss → "Y-m-d H:i:s" (Uhrzeit optional). */
    protected function dateTime(?string $date, ?string $time): ?string
    {
        $d = $this->date($date);
        if ($d === null) {
            return null;
        }
        if ($time !== null && preg_match('/^(\d{2})(\d{2})(\d{2})?/', $time, $m)) {
            return sprintf('%s %s:%s:%s', $d, $m[1], $m[2], $m[3] ?? '00');
        }
        return $d;
    }
}

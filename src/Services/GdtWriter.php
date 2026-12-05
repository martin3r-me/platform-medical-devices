<?php

namespace Platform\MedicalDevices\Services;

/**
 * Baut GDT-Sätze für den Rückweg (nodera → Gerät), v.a. 6302 "Neue Untersuchung anfordern".
 *
 * Zeile = LLL (Länge inkl. CRLF) + FFFF (Feldkennung) + Inhalt + CRLF, Zeichensatz ISO-8859-1
 * (9206 = 3). 8100 = Länge des ganzen Satzes in Bytes.
 */
class GdtWriter
{
    /**
     * @param array{number:string,last_name:?string,first_name:?string,birth_date:?string,gender:?string} $patient
     * @param array{receiver?:?string,sender?:?string,test_method?:?string} $options
     * @return string Rohbytes (ISO-8859-1, CRLF)
     */
    public function newExamination(array $patient, array $options = []): string
    {
        $fields = [
            ['8000', '6302'],
            ['8100', '00000'],   // Platzhalter, wird unten gesetzt
        ];
        if (!empty($options['receiver'])) {
            $fields[] = ['8315', $options['receiver']];
        }
        if (!empty($options['sender'])) {
            $fields[] = ['8316', $options['sender']];
        }
        $fields[] = ['9206', '3'];
        $fields[] = ['9218', '02.10'];
        $fields[] = ['3000', $this->clip($patient['number'], 15)];
        $fields[] = ['3101', $this->clip($patient['last_name'] ?? '', 28)];
        $fields[] = ['3102', $this->clip($patient['first_name'] ?? '', 28)];
        if ($dob = $this->gdtDate($patient['birth_date'] ?? null)) {
            $fields[] = ['3103', $dob];
        }
        if ($sex = $this->sex($patient['gender'] ?? null)) {
            $fields[] = ['3110', $sex];
        }
        if (!empty($options['test_method'])) {
            $fields[] = ['8402', $options['test_method']];
        }

        $render = fn (array $fs) => implode('', array_map(fn ($f) => $this->line($f[0], $f[1]), $fs));

        // 8100 hat feste Breite (5 Stellen) → Gesamtlänge ändert sich durch das Einsetzen nicht.
        $total = strlen($render($fields));
        $fields[1] = ['8100', sprintf('%05d', $total)];

        return $render($fields);
    }

    protected function line(string $field, string $content): string
    {
        $bytes = mb_convert_encoding($field . $content, 'ISO-8859-1', 'UTF-8');
        return sprintf('%03d', strlen($bytes) + 5) . $bytes . "\r\n";
    }

    protected function clip(string $v, int $max): string
    {
        // GDT kennt keine Zeilenumbrüche im Inhalt.
        $v = trim(preg_replace('/[\r\n]+/', ' ', $v));
        return mb_substr($v, 0, $max);
    }

    /** Y-m-d (oder Carbon-String) → ddmmyyyy */
    protected function gdtDate(?string $v): ?string
    {
        if (!$v || !preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $v, $m)) {
            return null;
        }
        return $m[3] . $m[2] . $m[1];
    }

    /** 3110: 1 = männlich, 2 = weiblich (sonst weglassen). */
    protected function sex(?string $gender): ?string
    {
        return match (mb_strtolower(trim((string) $gender))) {
            'männlich', 'maennlich', 'm', 'male', 'mann' => '1',
            'weiblich', 'w', 'f', 'female', 'frau'      => '2',
            default                                       => null,
        };
    }
}

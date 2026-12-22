<?php

declare(strict_types=1);

class MeterTile extends IPSModuleStrict
{
    private const STATUS_VARIABLE_INVALID = 201;

    // Archive Control, documented core module of IP-Symcon.
    private const ARCHIVE_MODULE_ID = '{43192F0B-135B-4CE7-A0A7-1475603F3060}';
    private const AGGREGATION_COUNTER = 1;
    private const LEVEL_HOUR = 0;
    private const LEVEL_DAY = 1;
    private const LEVEL_MONTH = 3;
    private const LEVEL_YEAR = 4;

    private const TIMER_VALUES = 'SendValues';
    private const TIMER_STATE = 'SendState';
    private const VALUES_DELAY = 2000;
    private const STATE_INTERVAL = 300000;
    private const MAX_OFFSET = 4000;

    private const DEFAULT_UNITS = [
        'water'  => 'm³',
        'power'  => 'kWh',
        'feedin' => 'kWh',
        'gas'    => 'm³',
        'heat'   => 'MWh',
        'other'  => ''
    ];

    // Range => [level of the bars, level of the whole period]
    private const RANGES = [
        'day'   => [self::LEVEL_HOUR, self::LEVEL_DAY],
        'month' => [self::LEVEL_DAY, self::LEVEL_MONTH],
        'year'  => [self::LEVEL_MONTH, self::LEVEL_YEAR]
    ];

    public function Create(): void
    {
        parent::Create();

        $this->RegisterPropertyString('Meters', '[]');
        $this->RegisterTimer(self::TIMER_VALUES, 0, 'IPS_RequestAction(' . $this->InstanceID . ', "' . self::TIMER_VALUES . '", true);');
        $this->RegisterTimer(self::TIMER_STATE, 0, 'IPS_RequestAction(' . $this->InstanceID . ', "' . self::TIMER_STATE . '", true);');
        $this->RegisterMessage(0, IPS_KERNELSTARTED);
        // The same HTML is also used for the maximized tile (IP-Symcon 9.1 or later).
        $this->SetVisualizationType(INSTANCE_VISUALIZATION_TYPE_HTML_FULLSCREEN);
    }

    public function ApplyChanges(): void
    {
        parent::ApplyChanges();

        $this->SetTimerInterval(self::TIMER_VALUES, 0);
        $this->SetTimerInterval(self::TIMER_STATE, 0);
        foreach ($this->GetMessageList() as $senderID => $messages) {
            foreach ($messages as $message) {
                if ($message === VM_UPDATE || $message === VM_DELETE) {
                    $this->UnregisterMessage((int) $senderID, $message);
                }
            }
        }
        foreach ($this->GetReferenceList() as $referenceID) {
            $this->UnregisterReference($referenceID);
        }

        // Other objects may not exist yet during startup; IPS_KERNELSTARTED calls ApplyChanges again.
        if (IPS_GetKernelRunlevel() !== KR_READY) {
            return;
        }

        $meters = $this->readMeters();
        $status = $meters === [] ? IS_INACTIVE : IS_ACTIVE;
        foreach ($meters as $meter) {
            if (!$this->isUsable($meter['VariableID'])) {
                $status = self::STATUS_VARIABLE_INVALID;
                continue;
            }
            $this->RegisterReference($meter['VariableID']);
            $this->RegisterMessage($meter['VariableID'], VM_UPDATE);
            $this->RegisterMessage($meter['VariableID'], VM_DELETE);
        }
        $this->SetStatus($status);
        if ($meters !== []) {
            $this->SetTimerInterval(self::TIMER_STATE, self::STATE_INTERVAL);
        }
        $this->sendState();
    }

    public function MessageSink(int $TimeStamp, int $SenderID, int $Message, array $Data): void
    {
        switch ($Message) {
            case IPS_KERNELSTARTED:
                $this->ApplyChanges();
                break;
            case VM_UPDATE:
                // Some meters report every second, so updates are collected. $Data[1]: value has changed
                if (($Data[1] ?? true) && $this->GetTimerInterval(self::TIMER_VALUES) === 0) {
                    $this->SetTimerInterval(self::TIMER_VALUES, self::VALUES_DELAY);
                }
                break;
            case VM_DELETE:
                $this->SetStatus(self::STATUS_VARIABLE_INVALID);
                $this->sendState();
                break;
        }
    }

    public function RequestAction(string $Ident, mixed $Value): void
    {
        switch ($Ident) {
            case self::TIMER_VALUES:
                $this->SetTimerInterval(self::TIMER_VALUES, 0);
                $this->sendValues();
                break;
            case self::TIMER_STATE:
                $this->sendState();
                break;
            case 'LoadSeries':
                $this->loadSeries($Value);
                break;
            default:
                $this->SendDebug('RequestAction', 'Unknown ident: ' . $Ident, 0);
        }
    }

    public function GetVisualizationTile(): string
    {
        $html = file_get_contents(__DIR__ . '/module.html');
        if ($html === false) {
            return '';
        }

        // JSON_HEX_TAG prevents configured texts from closing the script element.
        return $html . '<script>handleMessage(' . json_encode($this->getState(), JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE) . ');</script>';
    }

    private function readMeters(): array
    {
        $rows = json_decode($this->ReadPropertyString('Meters'), true);
        if (!is_array($rows)) {
            $this->SendDebug('Configuration', 'The meter list is not readable.', 0);
            return [];
        }

        return array_map(static function (array $row): array {
            $type = (string) ($row['Type'] ?? 'other');
            $type = isset(self::DEFAULT_UNITS[$type]) ? $type : 'other';
            $unit = trim((string) ($row['Unit'] ?? ''));
            return [
                'Name'            => trim((string) ($row['Name'] ?? '')),
                'Type'            => $type,
                'VariableID'      => (int) ($row['VariableID'] ?? 0),
                'Number'          => trim((string) ($row['Number'] ?? '')),
                'Location'        => trim((string) ($row['Location'] ?? '')),
                'Unit'            => $unit !== '' ? $unit : self::DEFAULT_UNITS[$type],
                'Digits'          => max(0, min(4, (int) ($row['Digits'] ?? 3))),
                'CalibratedUntil' => max(0, (int) ($row['CalibratedUntil'] ?? 0))
            ];
        }, array_values(array_filter($rows, 'is_array')));
    }

    private function isUsable(int $variableID): bool
    {
        return $variableID > 0
            && IPS_VariableExists($variableID)
            && in_array(IPS_GetVariable($variableID)['VariableType'], [VARIABLETYPE_INTEGER, VARIABLETYPE_FLOAT], true);
    }

    private function getState(): array
    {
        $archiveID = $this->getArchiveID();
        $meters = [];
        foreach ($this->readMeters() as $meter) {
            $variableID = $meter['VariableID'];
            $usable = $this->isUsable($variableID);
            $counter = $usable && $this->isCounter($archiveID, $variableID);
            $series = null;
            if ($counter) {
                $series = [];
                foreach (array_keys(self::RANGES) as $range) {
                    $series[$range] = $this->getSeries($archiveID, $variableID, $range, 0);
                }
            }
            $meters[] = [
                'name'            => $meter['Name'],
                'type'            => $meter['Type'],
                'number'          => $meter['Number'],
                'location'        => $meter['Location'],
                'unit'            => $meter['Unit'],
                'digits'          => $meter['Digits'],
                'calibratedUntil' => $meter['CalibratedUntil'],
                'value'           => $usable ? (float) GetValue($variableID) : null,
                'problem'         => !$usable ? 'variable' : (!$counter ? 'archive' : ''),
                'series'          => $series
            ];
        }

        return ['type' => 'state', 'time' => time(), 'meters' => $meters];
    }

    private function sendState(): void
    {
        $this->send($this->getState());
    }

    private function sendValues(): void
    {
        $values = [];
        foreach ($this->readMeters() as $meter) {
            $values[] = $this->isUsable($meter['VariableID']) ? (float) GetValue($meter['VariableID']) : null;
        }
        $this->send(['type' => 'values', 'values' => $values]);
    }

    // Answers a tile that pages to an earlier day, month or year.
    private function loadSeries(mixed $value): void
    {
        $request = is_string($value) ? json_decode($value, true) : null;
        $index = is_array($request) ? ($request['meter'] ?? null) : null;
        $range = is_array($request) ? ($request['range'] ?? null) : null;
        $offset = is_array($request) ? ($request['offset'] ?? null) : null;
        $meters = $this->readMeters();
        if (
            !is_int($index) || !isset($meters[$index])
            || !is_string($range) || !isset(self::RANGES[$range])
            || !is_int($offset) || $offset < 0 || $offset > self::MAX_OFFSET
        ) {
            $this->SendDebug('LoadSeries', 'Invalid request.', 0);
            return;
        }

        $archiveID = $this->getArchiveID();
        $variableID = $meters[$index]['VariableID'];
        if (!$this->isUsable($variableID) || !$this->isCounter($archiveID, $variableID)) {
            return;
        }
        $this->send([
            'type'   => 'series',
            'meter'  => $index,
            'range'  => $range,
            'offset' => $offset,
            'series' => $this->getSeries($archiveID, $variableID, $range, $offset)
        ]);
    }

    private function send(array $message): void
    {
        $this->UpdateVisualizationValue(json_encode($message, JSON_INVALID_UTF8_SUBSTITUTE));
    }

    private function getArchiveID(): int
    {
        return IPS_GetInstanceListByModuleID(self::ARCHIVE_MODULE_ID)[0] ?? 0;
    }

    private function isCounter(int $archiveID, int $variableID): bool
    {
        return $archiveID > 0
            && AC_GetLoggingStatus($archiveID, $variableID)
            && AC_GetAggregationType($archiveID, $variableID) === self::AGGREGATION_COUNTER;
    }

    private function getSeries(int $archiveID, int $variableID, string $range, int $offset): array
    {
        [$barLevel, $periodLevel] = self::RANGES[$range];
        $start = $this->getStart($range, $offset);
        $end = $this->getStart($range, $offset - 1);

        $count = match ($range) {
            'day'   => 24,
            'month' => (int) $start->format('t'),
            'year'  => 12
        };
        $values = array_fill(0, $count, 0.0);
        foreach ($this->getAggregated($archiveID, $variableID, $barLevel, $start, $end) as $record) {
            $slot = match ($range) {
                'day'   => (int) date('G', $record['TimeStamp']),
                'month' => (int) date('j', $record['TimeStamp']) - 1,
                'year'  => (int) date('n', $record['TimeStamp']) - 1
            };
            // For counters "Avg" holds the consumption. Adding also covers the doubled hour in autumn.
            $values[$slot] += $record['Avg'];
        }

        $previous = 0.0;
        foreach ($this->getAggregated($archiveID, $variableID, $periodLevel, $this->getStart($range, $offset + 1), $start) as $record) {
            $previous += $record['Avg'];
        }

        return [
            'start'    => $start->format('Y-m-d'),
            'values'   => array_map(static fn (float $value): float => round($value, 4), $values),
            'total'    => round(array_sum($values), 4),
            'previous' => round($previous, 4)
        ];
    }

    private function getStart(string $range, int $offset): DateTimeImmutable
    {
        $today = new DateTimeImmutable('today');
        return match ($range) {
            'day'   => $today->modify(sprintf('%+d days', -$offset)),
            'month' => $today->modify('first day of this month')->modify(sprintf('%+d months', -$offset)),
            'year'  => $today->setDate((int) $today->format('Y') - $offset, 1, 1)
        };
    }

    private function getAggregated(int $archiveID, int $variableID, int $level, DateTimeImmutable $start, DateTimeImmutable $end): array
    {
        // Warnings occur while the archive is re-aggregating; the next refresh tries again.
        $records = @AC_GetAggregatedValues($archiveID, $variableID, $level, $start->getTimestamp(), $end->getTimestamp() - 1, 0);
        if (!is_array($records)) {
            $this->SendDebug('Archive', 'No aggregated values for variable ' . $variableID, 0);
            return [];
        }
        return $records;
    }
}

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

    // Range => aggregation level of the bars
    private const RANGES = [
        'day'   => self::LEVEL_HOUR,
        'month' => self::LEVEL_DAY,
        'year'  => self::LEVEL_MONTH
    ];

    public function Create(): void
    {
        parent::Create();

        $this->RegisterPropertyString('Meters', '[]');
        $this->RegisterPropertyString('TileConsumption', 'year');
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

    // Offers the configured meters as source for the reading dates.
    public function GetConfigurationForm(): string
    {
        $form = json_decode(file_get_contents(__DIR__ . '/form.json'), true);
        $meters = $this->readMeters();
        $options = [];
        foreach ($meters as $meter) {
            if ($meter['VariableID'] > 0) {
                $caption = $meter['Name'] !== '' ? $meter['Name'] : $this->Translate('Meter') . ' ' . $meter['VariableID'];
                $options[$meter['VariableID']] ??= ['caption' => $caption, 'value' => $meter['VariableID']];
            }
        }
        // A removed source stays selectable, so the dialog keeps the stored value.
        foreach ($meters as $meter) {
            $source = $meter['ReadingsFrom'];
            if ($source > 0) {
                $options[$source] ??= ['caption' => $this->Translate('Missing meter') . ' ' . $source, 'value' => $source];
            }
        }
        foreach ($form['elements'] as &$element) {
            if (($element['name'] ?? '') !== 'Meters') {
                continue;
            }
            foreach ($element['form'] as &$field) {
                if (($field['name'] ?? '') === 'ReadingsFrom') {
                    $field['options'] = array_merge($field['options'], array_values($options));
                }
            }
            unset($field);
        }
        unset($element);
        return json_encode($form, JSON_INVALID_UTF8_SUBSTITUTE);
    }

    // Version 0.1 stored a single reading per meter in three fields; it becomes the first entry of the list.
    public function Migrate(string $JSONData): string
    {
        parent::Migrate($JSONData);

        $data = json_decode($JSONData);
        $rows = is_string($data->configuration->Meters ?? null) ? json_decode($data->configuration->Meters, true) : null;
        if (!is_array($rows)) {
            return '';
        }
        $changed = false;
        foreach ($rows as &$row) {
            if (!is_array($row) || isset($row['Readings'])) {
                continue;
            }
            $readings = self::readLegacyReading($row);
            if ($readings === []) {
                continue;
            }
            $row['Readings'] = $readings;
            unset($row['ReadingDate'], $row['ReadingValueKnown'], $row['ReadingValue']);
            $changed = true;
        }
        unset($row);

        $meters = $changed ? json_encode($rows) : false;
        if ($meters === false) {
            return '';
        }
        $data->configuration->Meters = $meters;
        $result = json_encode($data);
        return $result === false ? '' : $result;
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

        $meters = array_map(static function (array $row): array {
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
                'CalibratedUntil' => max(0, (int) ($row['CalibratedUntil'] ?? 0)),
                'ReadingsFrom'    => max(0, (int) ($row['ReadingsFrom'] ?? 0)),
                'Readings'        => self::readReadings($row['Readings'] ?? self::readLegacyReading($row))
            ];
        }, array_values(array_filter($rows, 'is_array')));

        $lists = array_map(static fn (array $meter): array => self::addLinkedDates($meter, $meters), $meters);
        foreach ($lists as $index => $list) {
            $meters[$index]['Readings']['list'] = $list;
        }
        return $meters;
    }

    // Adds the reading dates of the linked meter, also if that one is linked itself. Meter readings are never
    // taken over: they belong to one meter and come from its own entry for the same date.
    private static function addLinkedDates(array $meter, array $meters): array
    {
        $byID = [];
        foreach ($meters as $other) {
            $byID[$other['VariableID']] ??= $other;
        }
        $list = [];
        foreach ($meter['Readings']['list'] as $reading) {
            $list[$reading['date']->format('Y-m-d')] = $reading;
        }
        $visited = [$meter['VariableID'] => true];
        $source = $meter['ReadingsFrom'];
        while ($source > 0 && isset($byID[$source]) && !isset($visited[$source])) {
            $visited[$source] = true;
            foreach ($byID[$source]['Readings']['list'] as $reading) {
                $list[$reading['date']->format('Y-m-d')] ??= ['date' => $reading['date'], 'value' => null];
            }
            $source = $byID[$source]['ReadingsFrom'];
        }
        krsort($list);
        return array_values($list);
    }

    // Returns valid readings as [date, value or null], newest first, and whether a date had to be ignored.
    private static function readReadings(mixed $rows): array
    {
        $rows = is_string($rows) ? json_decode($rows, true) : $rows;
        $today = new DateTimeImmutable('today');
        $list = [];
        $ignored = false;
        foreach (is_array($rows) ? $rows : [] as $row) {
            $date = is_array($row) ? self::parseDate((string) ($row['Date'] ?? '')) : null;
            if ($date === null || $date > $today) {
                $ignored = true;
                continue;
            }
            $value = (float) ($row['Value'] ?? 0);
            $list[$date->format('Y-m-d')] = ['date' => $date, 'value' => $value > 0 ? $value : null];
        }
        krsort($list);
        return ['list' => array_values($list), 'ignored' => $ignored];
    }

    private static function parseDate(string $text): ?DateTimeImmutable
    {
        if (preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/', trim($text), $match) !== 1) {
            return null;
        }
        [, $day, $month, $year] = array_map('intval', $match);
        return $year >= 1970 && checkdate($month, $day, $year) ? (new DateTimeImmutable('today'))->setDate($year, $month, $day) : null;
    }

    // SelectDate stored a JSON object with year, month and day; all are 0 if no date was selected.
    private static function readLegacyReading(array $row): array
    {
        $date = $row['ReadingDate'] ?? null;
        $date = is_string($date) ? json_decode($date, true) : $date;
        if (!is_array($date) || (int) ($date['year'] ?? 0) === 0) {
            return [];
        }
        return [[
            'Date'  => sprintf('%02d.%02d.%04d', $date['day'] ?? 0, $date['month'] ?? 0, $date['year']),
            'Value' => ($row['ReadingValueKnown'] ?? false) === true ? (float) ($row['ReadingValue'] ?? 0) : 0
        ]];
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
        $firstTimes = $this->getFirstTimes($archiveID);
        $meters = [];
        foreach ($this->readMeters() as $meter) {
            $variableID = $meter['VariableID'];
            $usable = $this->isUsable($variableID);
            $counter = $usable && $this->isCounter($archiveID, $variableID);
            $first = $firstTimes[$variableID] ?? null;
            $series = $counter ? $this->getAllSeries($archiveID, $variableID, $first) : null;
            $meters[] = [
                'id'              => $variableID,
                'name'            => $meter['Name'],
                'type'            => $meter['Type'],
                'number'          => $meter['Number'],
                'location'        => $meter['Location'],
                'unit'            => $meter['Unit'],
                'digits'          => $meter['Digits'],
                'calibratedUntil' => $meter['CalibratedUntil'],
                'value'           => $usable ? (float) GetValue($variableID) : null,
                'problem'         => match (true) {
                    !$usable         => 'variable',
                    !$counter        => 'archive',
                    $series === null => 'unavailable',
                    default          => ''
                },
                'first'           => $first?->format('Y-m-d'),
                'series'          => $series,
                'reading'         => $this->getReading($meter, $series !== null ? $archiveID : 0, $first),
                'readingIgnored'  => $meter['Readings']['ignored']
            ];
        }

        return [
            'type'        => 'state',
            'time'        => time(),
            'consumption' => $this->ReadPropertyString('TileConsumption') === 'reading' ? 'reading' : 'year',
            'meters'      => $meters
        ];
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
            || !is_string($range) || (!isset(self::RANGES[$range]) && $range !== 'reading')
            || !is_int($offset) || $offset < 0 || $offset > self::MAX_OFFSET
            || ($range === 'reading' && !isset($meters[$index]['Readings']['list'][$offset]))
        ) {
            $this->SendDebug('LoadSeries', 'Invalid request.', 0);
            return;
        }

        $archiveID = $this->getArchiveID();
        $variableID = $meters[$index]['VariableID'];
        // Without an answer the tile would wait forever, so failures are answered with null.
        $series = null;
        if ($this->isUsable($variableID) && $this->isCounter($archiveID, $variableID)) {
            $first = $this->getFirstTimes($archiveID)[$variableID] ?? null;
            $series = $range === 'reading'
                ? $this->getReadingSeries($archiveID, $variableID, $meters[$index]['Readings']['list'], $offset, $first)
                : $this->getSeries($archiveID, $variableID, $range, $offset, $first);
        }
        $this->send([
            'type'   => 'series',
            'meter'  => $index,
            'id'     => $variableID,
            'range'  => $range,
            'offset' => $offset,
            'series' => $series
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

    // Returns the first day with archived data by variable ID.
    private function getFirstTimes(int $archiveID): array
    {
        $days = [];
        foreach ($archiveID > 0 ? AC_GetAggregationVariables($archiveID, false) : [] as $variable) {
            if ($variable['FirstTime'] > 0) {
                $days[$variable['VariableID']] = (new DateTimeImmutable('today'))->setTimestamp($variable['FirstTime'])->setTime(0, 0);
            }
        }
        return $days;
    }

    private function getAllSeries(int $archiveID, int $variableID, ?DateTimeImmutable $first): ?array
    {
        $all = [];
        foreach (array_keys(self::RANGES) as $range) {
            $series = $this->getSeries($archiveID, $variableID, $range, 0, $first);
            if ($series === null) {
                return null;
            }
            $all[$range] = $series;
        }
        return $all;
    }

    // Returns null if the archive does not answer; this must not look like a consumption of 0.
    private function getSeries(int $archiveID, int $variableID, string $range, int $offset, ?DateTimeImmutable $first): ?array
    {
        $start = $this->getStart($range, $offset);
        $previousStart = $this->getStart($range, $offset + 1);
        $values = $this->getBars($archiveID, $variableID, $range, $start, $this->getStart($range, $offset - 1));
        $previousValues = $this->getBars($archiveID, $variableID, $range, $previousStart, $start);
        if ($values === null || $previousValues === null) {
            return null;
        }

        $previous = null;
        if ($first !== null && $first <= $previousStart) {
            $previous = $offset > 0
                ? array_sum($previousValues)
                : $this->getPreviousUntilNow($archiveID, $variableID, $range, $previousStart, $previousValues);
            if ($previous === null) {
                return null;
            }
        }

        return [
            'start'          => $start->format('Y-m-d'),
            'since'          => $first !== null && $first > $start ? $first->format('Y-m-d') : null,
            'values'         => $this->roundAll($values),
            'total'          => round(array_sum($values), 4),
            'previousValues' => $first !== null && $first < $start ? $this->roundAll($previousValues) : null,
            'previous'       => $previous === null ? null : round($previous, 4)
        ];
    }

    private function getBars(int $archiveID, int $variableID, string $range, DateTimeImmutable $start, DateTimeImmutable $end): ?array
    {
        $records = $this->getAggregated($archiveID, $variableID, self::RANGES[$range], $start, $end);
        if ($records === null) {
            return null;
        }
        $count = match ($range) {
            'day'   => 24,
            'month' => (int) $start->format('t'),
            'year'  => 12
        };
        $values = array_fill(0, $count, 0.0);
        foreach ($records as $record) {
            $slot = match ($range) {
                'day'   => (int) date('G', $record['TimeStamp']),
                'month' => (int) date('j', $record['TimeStamp']) - 1,
                'year'  => (int) date('n', $record['TimeStamp']) - 1
            };
            // For counters "Avg" holds the consumption. Adding also covers the doubled hour in autumn.
            $values[$slot] += $record['Avg'];
        }
        return $values;
    }

    // Consumption of the previous period up to the same point in time. The running hour or day counts proportionally.
    private function getPreviousUntilNow(int $archiveID, int $variableID, string $range, DateTimeImmutable $previousStart, array $previousValues): ?float
    {
        $now = new DateTimeImmutable();
        $day = (int) $now->format('j') - 1 + $this->getDayFraction($now);
        if ($range === 'day') {
            return $this->sumUntil($previousValues, $this->getDayFraction($now) * 24);
        }
        if ($range === 'month') {
            return $this->sumUntil($previousValues, $day);
        }

        $month = (int) $now->format('n') - 1;
        $monthStart = $previousStart->modify(sprintf('+%d months', $month));
        $days = $this->getBars($archiveID, $variableID, 'month', $monthStart, $monthStart->modify('+1 month'));
        return $days === null ? null : $this->sumUntil($previousValues, $month) + $this->sumUntil($days, $day);
    }

    private function sumUntil(array $values, float $position): float
    {
        $whole = (int) floor($position);
        return array_sum(array_slice($values, 0, $whole)) + ($values[$whole] ?? 0.0) * ($position - $whole);
    }

    private function getDayFraction(DateTimeImmutable $time): float
    {
        return ((int) $time->format('G') * 3600 + (int) $time->format('i') * 60 + (int) $time->format('s')) / 86400;
    }

    private function roundAll(array $values): array
    {
        return array_map(static fn (float $value): float => round($value, 4), $values);
    }

    // The last reading with the consumption since then, and the periods between earlier readings.
    // With a known meter reading the tile calculates the current total itself, so it follows every new value.
    private function getReading(array $meter, int $archiveID, ?DateTimeImmutable $first): ?array
    {
        $readings = $meter['Readings']['list'];
        if ($readings === []) {
            return null;
        }
        $periods = [];
        for ($index = 1; $index < count($readings); $index++) {
            $periods[] = [
                'start' => $readings[$index]['date']->format('Y-m-d'),
                'end'   => $readings[$index - 1]['date']->format('Y-m-d'),
                'total' => $this->getExactTotal($readings, $index)
            ];
        }
        return [
            'date'    => $readings[0]['date']->format('Y-m-d'),
            'value'   => $readings[0]['value'],
            'series'  => $archiveID > 0 ? $this->getReadingSeries($archiveID, $meter['VariableID'], $readings, 0, $first) : null,
            'periods' => $periods
        ];
    }

    // Difference of two known readings. A lower newer reading means that the meter was replaced: null, use the archive.
    private function getExactTotal(array $readings, int $index): ?float
    {
        $from = $readings[$index]['value'];
        $to = $readings[$index - 1]['value'] ?? null;
        return $from !== null && $to !== null && $to >= $from ? round($to - $from, 4) : null;
    }

    // Bars per month from a reading to the next one, or until now for the last reading (index 0).
    private function getReadingSeries(int $archiveID, int $variableID, array $readings, int $index, ?DateTimeImmutable $first): ?array
    {
        $date = $readings[$index]['date'];
        $end = $index > 0 ? $readings[$index - 1]['date'] : new DateTimeImmutable('tomorrow');
        $exact = $index > 0 ? $this->getExactTotal($readings, $index) : null;
        $since = $first !== null && $first > $date ? $first : null;
        if ($since !== null && $since >= $end) {
            // Completely before the archive: only known readings can provide a total.
            return ['start' => $date->format('Y-m-d'), 'since' => null, 'values' => [], 'total' => $exact, 'previousValues' => null, 'previous' => null];
        }

        $start = $since ?? $date;
        $values = $this->getMonthBars($archiveID, $variableID, $start, $end);
        $previousStart = $this->getYearBefore($date);
        $previousValues = null;
        if ($first !== null && $first <= $previousStart) {
            $previousEnd = $this->getYearBefore($index > 0 ? $end : new DateTimeImmutable());
            $previousValues = $this->getMonthBars($archiveID, $variableID, $previousStart, $previousEnd);
        }
        if ($values === null) {
            return null;
        }
        return [
            'start'          => $start->format('Y-m-d'),
            'since'          => $exact === null ? $since?->format('Y-m-d') : null,
            'values'         => $this->roundAll($values),
            'total'          => $exact ?? round(array_sum($values), 4),
            'previousValues' => $previousValues === null ? null : $this->roundAll($previousValues),
            'previous'       => $previousValues === null ? null : round(array_sum($previousValues), 4)
        ];
    }

    // February 29 becomes February 28 instead of March 1, so the months stay aligned.
    private function getYearBefore(DateTimeImmutable $time): DateTimeImmutable
    {
        $before = $time->modify('-1 year');
        return $before->format('n') === $time->format('n') ? $before : $before->modify('-1 day');
    }

    // Incomplete months at both ends are read as days, everything between as months.
    private function getMonthBars(int $archiveID, int $variableID, DateTimeImmutable $start, DateTimeImmutable $end): ?array
    {
        $month = static fn (DateTimeImmutable $time): int => (int) $time->format('Y') * 12 + (int) $time->format('n');
        $final = $end->modify('-1 second');
        $second = $start->modify('first day of next month');
        $last = $final->modify('first day of this month')->setTime(0, 0);

        $parts = $last < $second
            ? [[self::LEVEL_DAY, $start, $end]]
            : [[self::LEVEL_DAY, $start, $second], [self::LEVEL_MONTH, $second, $last], [self::LEVEL_DAY, $last, $end]];
        $values = array_fill(0, max(1, $month($final) - $month($start) + 1), 0.0);
        foreach ($parts as [$level, $from, $to]) {
            if ($from >= $to) {
                continue;
            }
            $records = $this->getAggregated($archiveID, $variableID, $level, $from, $to);
            if ($records === null) {
                return null;
            }
            foreach ($records as $record) {
                $time = (new DateTimeImmutable('today'))->setTimestamp($record['TimeStamp']);
                $share = $time->format('Y-m-d') === $end->format('Y-m-d') ? $this->getDayFraction($end) : 1.0;
                $values[$month($time) - $month($start)] += $record['Avg'] * $share;
            }
        }
        return $values;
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

    private function getAggregated(int $archiveID, int $variableID, int $level, DateTimeImmutable $start, DateTimeImmutable $end): ?array
    {
        // Warnings occur while the archive is re-aggregating; the next refresh tries again.
        $records = @AC_GetAggregatedValues($archiveID, $variableID, $level, $start->getTimestamp(), $end->getTimestamp() - 1, 0);
        if (!is_array($records)) {
            $this->SendDebug('Archive', 'No aggregated values for variable ' . $variableID, 0);
            return null;
        }
        return $records;
    }
}

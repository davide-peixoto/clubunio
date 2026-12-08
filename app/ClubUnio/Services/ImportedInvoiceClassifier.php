<?php

namespace App\ClubUnio\Services;

/** Deterministic descriptive classification. Never identifies people or infers payment from text. */
final class ImportedInvoiceClassifier
{
    private function text(string $text): string
    {
        $text = html_entity_decode(strip_tags(preg_replace('~<br\s*/?>|</?(?:p|div|li|ul|ol|h[1-6]|tr|td)\b[^>]*>~i', ' ', $text)), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/\s+/u', ' ', strtr(mb_strtolower($text), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss'])));
    }

    private function categories(string $text): array
    {
        $patterns = [
            'contribution' => '~\b(?:mitglieder\s*beitrag|mitgliedsbeitrag|jahresbeitrag|passivbeitrag|familienmitgliedschaft|aktivbeitrag|beitragsrechnung|mtg-[a-z]|nachrechnung\s+beitrag)\b|\bbeitrag\s+(?:saison|rueckrunde|rr\b|trainingsgruppe)\b|^beitrag$~u',
            'fine' => '~\b(?:bussen?|strafe[n]?|strafverfuegung(?:en)?|kartenstrafe[n]?|forfait)\b~u',
            'kit' => '~\b(?:trainerset|trainingsset|dressbezug|dress|trikots?|matchtrikots?|trainerausruestung|sporthose|stutzen|rucksack|logo\s+badge|nummerierung|druck\s+initialen|th\s+shirt)\b~u',
            'merchandise' => '~\b(?:merchandising|merchandise|fanartikel|fanschal|wimpel|hoodie|cap|muetze)\b~u',
            'other' => '~\b(?:miete|vermietung|kunstrasenmiete|platzmiete|raummiete|hallenmiete|busmiete|reservation\s+stuetzpunkttrainings?|clubhaus|(?:spieler|matchball)?sponsoring|vereinspartnerschaft|bandenwerbung|inserate?|anzeigen?|spots|unterstuetzungsbeitrag|unterstuetzung|schadenfall|kursbeitrag|fortbildungskurs|trainerausbildung|leiterkurs|aufwandsentschaedigung|rueck(?:zahlung|erstattung)|provision|privision|notebook|markierfarbe|linienfarbe|matchball|baelle|bewilligung|ausflug|ersatzbank|anteil\s+kooperation|beitrag\s+gemeinde|(?:abrechnung|beteiligung)\s+camp)\b|\bsvs\s*-\s*spots\b~u',
        ];

        return array_keys(array_filter($patterns, fn ($pattern) => preg_match($pattern, $text) === 1));
    }

    /** calendarPolicy is an explicit operator choice, never derived from invoice issue date. */
    public function classify(string $title, array $positions, ?string $calendarPolicy = null, bool $annualTitleStartsSeason = false, bool $repairReversedAnnualPeriods = false): array
    {
        if (! in_array($calendarPolicy, [null, 'starting', 'ending', 'separate'], true)) {
            throw new \InvalidArgumentException('Unknown calendar policy');
        }
        $texts = [$this->text($title)];
        $categories = [];
        $unknown = 0;
        $ancillary = 0;
        foreach ($positions as $position) {
            $text = $this->text((string) ($position['text'] ?? ''));
            $texts[] = $text;
            if (($position['is_optional'] ?? false) || ($position['type'] ?? '') === 'KbPositionText') {
                continue;
            }
            if (($position['type'] ?? '') === 'KbPositionDiscount' || preg_match('~\b(?:familienrabatt|rabatt|reduktion|nachlass)\b~u', $text)) {
                continue;
            }
            if (preg_match('~\b(?:passanmeldung(?:en)?|passgebuehr|spesen|depot\s+(?:trainingsmaterial|material)|bereits\s+bezahlter\s+betrag)\b~u', $text)) {
                $ancillary++;

                continue;
            }
            $found = $this->categories($text);
            if (! $found) {
                $unknown++;
            }
            $categories = array_unique([...$categories, ...$found]);
        }
        $reviews = [];
        $evidence = [];
        $category = null;
        if (count($categories) === 1 && $unknown === 0) {
            $category = reset($categories);
            $evidence[] = 'financial_positions';
        } elseif (count($categories) > 1) {
            $reviews[] = 'mixed_categories';
        } elseif (count($categories) === 1) {
            $reviews[] = 'unknown_financial_position';
        } else {
            $titleKinds = $this->categories($texts[0]);
            if (count($titleKinds) === 1) {
                $category = $titleKinds[0];
                $evidence[] = 'explicit_invoice_title';
            } else {
                $reviews[] = 'category_unresolved';
            }
        }
        $seasons = [];
        $calendars = [];
        $crossingYears = [];
        $reversedAnnualYears = [];
        $invalidPeriods = 0;
        foreach ($texts as $text) {
            preg_match_all('~(?<!\d)((?:19|20)\d{2})\s*[/–-]\s*((?:19|20)\d{2}|\d{2})(?!\d)~u', $text, $pairs, PREG_SET_ORDER);
            preg_match_all('~\b(?:saison|rueckrunde|rr|beitragsrechnung)\s*(\d{2})\s*/\s*(\d{2})(?!\d)~u', $text, $short, PREG_SET_ORDER);
            foreach ([...$pairs, ...$short] as $pair) {
                $start = (int) $pair[1];
                if ($start < 100) {
                    $start += 2000;
                }$end = (int) $pair[2];
                if ($end < 100) {
                    $end = intdiv($start, 100) * 100 + $end;
                }if ($end === $start + 1) {
                    $seasons[$start.'/'.$end] = true;
                }
            }
            preg_match_all('~(?<!\d)(\d{1,2})\.(\d{1,2})\.(\d{4})\s*(?:-|–|bis)\s*(\d{1,2})\.(\d{1,2})\.(\d{4}|\d{2})(?!\d)~u', $text, $ranges, PREG_SET_ORDER);
            foreach ($ranges as $r) {
                [$sd,$sm,$sy,$ed,$em,$ey] = array_map('intval', array_slice($r, 1));
                if ($ey < 100) {
                    $ey = intdiv($sy, 100) * 100 + $ey;
                }
                if (! checkdate($sm, $sd, $sy) || ! checkdate($em, $ed, $ey)) {
                    $reviews[] = 'invalid_period';
                    $invalidPeriods++;

                    continue;
                }
                $from = sprintf('%04d-%02d-%02d', $sy, $sm, $sd);
                $to = sprintf('%04d-%02d-%02d', $ey, $em, $ed);
                if ($from > $to) {
                    if ($sd === 1 && $sm === 7 && $ed === 30 && $em === 6 && $sy === $ey) {
                        $reversedAnnualYears[] = $sy;
                    }
                    $reviews[] = 'invalid_period';
                    $invalidPeriods++;

                    continue;
                }
                if ($sy === $ey && $sm === 1 && $sd === 1 && $em === 12 && $ed === 31) {
                    $calendars[$sy] = true;

                    continue;
                }
                $start = $sy - ($sm < 7 ? 1 : 0);
                $end = $ey - ($em < 7 ? 1 : 0);
                if ($start === $end) {
                    $seasons[$start.'/'.($start + 1)] = true;
                } else {
                    $reviews[] = 'period_spans_seasons';
                    $crossingYears[] = [$sy, $ey];
                }
            }
        }
        if ($repairReversedAnnualPeriods && $annualTitleStartsSeason && $category === 'contribution'
            && $invalidPeriods > 0 && count($reversedAnnualYears) === $invalidPeriods
            && count(array_unique($reversedAnnualYears)) === 1 && ! $seasons && ! $calendars
            && preg_match('~^(?:beitragsrechnung|jahresbeitrag\s+spielerin)\s+((?:19|20)\d{2})$~u', $texts[0], $year)
            && (int) $year[1] === $reversedAnnualYears[0]) {
            $start = $reversedAnnualYears[0];
            $seasons[$start.'/'.($start + 1)] = true;
            $reviews = array_values(array_diff($reviews, ['invalid_period']));
            $evidence[] = 'operator_confirmed_reversed_annual_period';
        }
        if ($category === 'fine') {
            foreach ($texts as $text) {
                preg_match_all('~(?<!\d)(\d{1,2})\.(\d{1,2})\.((?:19|20)\d{2})(?!\d)~u', $text, $dates, PREG_SET_ORDER);
                foreach ($dates as [, $day, $month, $year]) {
                    if (! checkdate((int) $month, (int) $day, (int) $year)) {
                        $reviews[] = 'invalid_period';

                        continue;
                    }
                    $start = (int) $year - ((int) $month < 7 ? 1 : 0);
                    $seasons[$start.'/'.($start + 1)] = true;
                }
            }
        }
        // A named football season can coexist with a September-August sponsorship contract.
        if ($category === 'other' && count($seasons) === 1 && $crossingYears
            && ! in_array('invalid_period', $reviews, true)) {
            $start = (int) array_key_first($seasons);
            if (count(array_filter($crossingYears, fn ($years) => $years === [$start, $start + 1])) === count($crossingYears)) {
                $reviews = array_values(array_diff($reviews, ['period_spans_seasons']));
                $evidence[] = 'explicit_season_with_contract_period';
            }
        }
        if ($calendarPolicy === 'separate' && $category === 'contribution' && ! $calendars && ! $seasons
            && ! array_intersect($reviews, ['invalid_period', 'period_spans_seasons', 'conflicting_periods'])
            && preg_match('~^passivbeitrag\s+((?:19|20)\d{2})$~u', $texts[0], $passiveYear)) {
            $calendars[(int) $passiveYear[1]] = true;
            $evidence[] = 'passive_calendar_title_policy';
        }
        $calendar = count($calendars) === 1 ? (int) array_key_first($calendars) : null;
        if (count($calendars) > 1) {
            $reviews[] = 'conflicting_periods';
        }
        if ($calendar !== null && in_array($calendarPolicy, ['starting', 'ending'], true)) {
            $start = $calendar - ($calendarPolicy === 'ending' ? 1 : 0);
            $seasons[$start.'/'.($start + 1)] = true;
            $evidence[] = 'operator_calendar_policy';
        }
        $season = count($seasons) === 1 ? array_key_first($seasons) : null;
        if (count($seasons) > 1 || ($calendar !== null && $season !== null && ! in_array($calendarPolicy, ['starting', 'ending'], true))) {
            $season = null;
            $reviews[] = 'conflicting_periods';
        }
        if (! $season && $calendar === null && $annualTitleStartsSeason && $category === 'contribution'
            && ! array_intersect($reviews, ['invalid_period', 'period_spans_seasons', 'conflicting_periods'])
            && preg_match('~^(?:beitragsrechnung(?:\s+saison)?|nachrechnung\s+beitrag)\s+((?:19|20)\d{2})$~u', $texts[0], $year)) {
            $start = (int) $year[1];
            $season = $start.'/'.($start + 1);
            $evidence[] = 'annual_contribution_title_policy';
        }
        if (array_intersect($reviews, ['invalid_period', 'period_spans_seasons', 'conflicting_periods'])) {
            $season = null;
        }
        preg_match_all('/(?:19|20)\d{2}/u', $texts[0], $titleYears);
        $titleYears = array_values(array_unique($titleYears[0]));
        $calendarVerified = $calendarPolicy === 'separate' && $category === 'contribution' && $calendar !== null
            && preg_match('/\bpassivbeitrag\b/u', implode(' ', $texts)) && $titleYears === [(string) $calendar]
            && ! array_intersect($reviews, ['invalid_period', 'period_spans_seasons', 'conflicting_periods']);
        if ($calendarVerified) {
            $evidence[] = 'verified_passive_calendar_year';
        }
        if (! $season && ! $calendarVerified) {
            if ($calendar !== null || $category === 'contribution') {
                $reviews[] = $calendar !== null ? 'calendar_year_requires_policy' : 'season_unresolved';
            } else {
                $evidence[] = 'season_not_required';
            }
        } else {
            $evidence[] = 'explicit_service_period';
        }

        return ['calendar_verified' => (bool) $calendarVerified, 'category' => $category, 'season' => $season, 'calendar_year' => $calendar,
            'contribution' => $category === 'contribution' && $ancillary === 0, 'ancillary_positions' => $ancillary, 'evidence' => array_values(array_unique($evidence)),
            'reviews' => array_values(array_unique($reviews))];
    }
}

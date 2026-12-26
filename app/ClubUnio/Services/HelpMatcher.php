<?php

namespace App\ClubUnio\Services;

/** Stateless ranking of a caller-supplied, visible catalogue. No lookup or persistence. */
final class HelpMatcher
{
    // Local search vocabulary for terms that people use instead of the editorial title.
    private const ALIASES = [
        'login' => 'passwort passwoerter passwortaenderung password login anmelden anmeldung logge einloggen passkey keycloak biometrie biometrics loginproblem zugang',
        'account_security' => 'mfa authenticator zweifaktor sicherheitscode sitzungsende abmelden logout verification',
        'expense' => 'spesen spesenbeleg spesenabrechnung spesenquittung belege beleg quittung expense expenses receipt receipts rueckerstattung reimbursement',
        'expense_review_accounting' => 'spesenfreigabe buchhaltung freigeben approve approval accounting',
        'material_stocktaking' => 'materialinventar materialbestand inventar inventur inventarisieren inventory stock stocktaking',
        'material_inventory' => 'material materialverwaltung ausruestung rueckgabe zurueckgeben equipment return',
        'training' => 'teamtraining trainingsplan training uebungen drills workout',
        'training_changes' => 'training trainingsabsage absagen absage abgesagt wiederherstellen cancel cancelled restore',
        'planning' => 'teamplanung teilnahme teamtermine zusagen participation attendance',
        'reservations' => 'bus vereinsbus reservieren reservierung busreservation busreservierung platzanfrage spielfeld buchen booking book reserve pitch',
        'translation' => 'chatnachrichten chatuebersetzung uebersetzen uebersetzung uebersetze zielsprache translate translation translating translator',
        'chat' => 'chat nachrichten nachricht messages message emoji',
        'push' => 'push pushnachrichten pushmitteilungen pushbenachrichtigungen pushnotifications',
        'notifications' => 'benachrichtigungen mitteilungen glocke inbox notifications',
        'tenants' => 'vereinswechsel vereinsauswahl mandantenwechsel tenant clubswitch',
        'privacy_requests' => 'kontoloeschung konto account loeschen loesche datenschutz delete deletion privacy',
        'members' => 'mitglieder mitgliederdaten members',
        'membership' => 'mitgliedschaft mitgliedsantrag mitglied mitgliedsanmeldung membership',
        'profile' => 'profil sprache profile language',
        'wallet' => 'mitgliederausweis mitgliederkarte wallet',
        'documents' => 'dokumente rechnung documents invoice invoices',
        'invoice_assistant' => 'rechnungsassistent invoiceassistant',
        'invoice_history' => 'rechnungshistorie originalrechnung zahlungssaldo balance',
        'keyboxes' => 'schluesselbox schluesselkasten keybox igloo',
        'facilities' => 'platzsperre platzstatus anlagenstatus closure',
        'clubhouse_requests' => 'clubhaus klubhaus vereinsheim clubhouse',
        'clubhouse_menu_import' => 'speisekarte menuekarte importieren import',
        'registration_access' => 'registrieren registrierung registration register',
        'access' => 'rollen rollenrechte berechtigungen permissions roles',
        'module_availability' => 'module modul modules',
    ];

    // These words can refine a result but do not identify a support topic on their own.
    private const MODIFIERS = 'anfragen anfrage kontrollieren einzeln bearbeiten verwalten anzeigen bewusst saisonbezogene
        buchen loeschen loesche absagen freigeben wiederherstellen zurueckgeben bestaetigen importieren aktivieren einrichten
        code book return delete change changes review import cancel cancelled restore individual available approve enable
        original automatic personal public handle read apply find correctly transfer account konto test';

    private const FILLER = [
        'de' => 'aber alle alles als auch auf aus bei bin bitte brauche braucht das dass dein dem den der des die dies diese diesem diesen dieser doch durch ein eine einen einer einem er es
            etwas eure fuer geht gibt habe haben hat hier hilfe helfen ich ihre ihren ihrem ist kann kannst koennen kein keine keinen keiner klappt bekomme machen macht man mehr mein meine meinen meiner meinem mich mir mit moechte muss nach nicht noch nur oder ohne seit sich sie sind soll ueber um und uns unsere unter vom von vor wann warum was welche welchen welcher wenn wer werden wie wieder wir wird wo woran wieso weshalb finde finden zeige zeigen funktioniert funktionieren problem probleme fehler fehlt pruefen oeffnen erstellen verwenden verwalten nutzen heute jetzt dringend leider immer bearbeiten bearbeitung vorbereiten speichern verwenden aktivieren',
        'en' => 'about after all also and any are before but can cannot could did does doing done for from get has have help how into its just like make more need not now only our please should some than that the their them then there these they this through using want was what when where which who why will with work works working would you your find show issue issues problem problems error failed failure check open create use manage today missing unable set save prepare',
    ];

    /**
     * @param array<string,array<string,array>> $guides Published payloads for one locale, grouped by web/app and stable key.
     * @return list<array{surface:string,key:string}>
     */
    public function rank(string $question, string $locale, string $preferred, array $guides): array
    {
        if (!isset(self::FILLER[$locale])) return [];
        $question = $this->normalize(mb_substr($question, 0, 1200));
        if ($question === '') return [];
        $preferred = $preferred === 'app' ? 'app' : 'web';
        $surfaces = [$preferred, $preferred === 'app' ? 'web' : 'app'];
        $titles = [];
        foreach ($surfaces as $surface) {
            foreach ($guides[$surface] ?? [] as $key => $guide) {
                $title = $this->normalize($guide['title']);
                if ($title === $question) return [compact('surface', 'key')];
                $titles[$surface][$key] = $title;
            }
        }

        $ignore = array_fill_keys(preg_split('/\s+/', self::FILLER[$locale].' clubunio app web browser support ticket'), true);
        $terms = strtr($question, ['log in'=>'login', 'sign in'=>'login', 'team training'=>'teamtraining',
            'push notifications'=>'pushnotifications', 'push benachrichtigungen'=>'pushbenachrichtigungen',
            'push mitteilungen'=>'pushmitteilungen', 'verein wechseln'=>'vereinswechsel', 'mitglied anmelden'=>'mitgliedsanmeldung', 'switch clubs'=>'clubswitch',
            'switch club'=>'clubswitch', 'change clubs'=>'clubswitch', 'creating invoice'=>'invoiceassistant']);
        if (preg_match('/\b(account|konto|profil|profile)\b/', $terms) && preg_match('/\b(delete|loesch\w*)\b/', $terms)) {
            $terms = 'kontoloeschung '.$terms;
        }
        if (preg_match('/\b(?:chat|chatnachricht\w*)\b/', $terms) && preg_match('/(?:uebersetz|translat)/', $terms)) {
            $terms = 'chatuebersetzung '.$terms;
        }
        $query = array_slice($this->terms($terms, $ignore), 0, 32, true);
        if (!$query) return [];
        $asksApp = preg_match('/\b(app|android|iphone|ios|handy|smartphone)\b/', $question);
        $asksWeb = preg_match('/\b(web|browser|desktop)\b/', $question);
        if ($asksApp !== $asksWeb) $preferred = $asksApp ? 'app' : 'web';

        // Rank rare headings more highly than generic words shared by most guides.
        $documents = $frequencies = [];
        foreach ($titles as $surface => $catalogue) {
            foreach ($catalogue as $key => $title) {
                $aliases = $this->terms(self::ALIASES[$key] ?? '', $ignore);
                $headings = $this->terms($title, $ignore) + $aliases;
                foreach ($headings as $term => $_) $frequencies[$term] = ($frequencies[$term] ?? 0) + 1;
                $documents[] = compact('surface', 'key', 'headings', 'aliases');
            }
        }
        $weights = [];
        foreach ($query as $word => $_) {
            $match = isset($frequencies[$word]) ? $word : $this->correction($word, $frequencies);
            $term = $match ?? $word;
            $weights[$term] = max($weights[$term] ?? 0, $term === $word ? 1.0 : 0.8);
        }

        $best = [];
        $modifiers = array_fill_keys(preg_split('/\s+/', self::MODIFIERS), true);
        foreach ($documents as $document) {
            ['surface'=>$surface, 'key'=>$key, 'headings'=>$headings] = $document;
            $matched = array_intersect_key($weights, $headings);
            if (!array_diff_key($matched, $modifiers)) continue;
            $score = 0;
            foreach ($matched as $term => $weight) {
                $boost = isset($document['aliases'][$term]) ? 1.25 : 1;
                $score += $weight * $boost * (1 + log(count($documents) / $frequencies[$term]));
            }
            $guide = $guides[$surface][$key];
            $rest = array_diff_key($weights, $matched);
            if ($rest) {
                $detail = implode(' ', [
                    $guide['intro'], ...array_column($guide['steps'], 'title'),
                    ...array_column($guide['steps'], 'body'), ...$guide['notes'],
                ]);
                $score += 1.5 * count(array_intersect_key($rest, $this->terms($this->normalize($detail), $ignore)));
            }
            if ($surface === $preferred) $score *= 1.12;
            if ($score > ($best[$key]['score'] ?? 0)) $best[$key] = compact('surface', 'key', 'score');
        }
        if (!$best) return [];
        usort($best, static fn($a,$b) => $b['score'] <=> $a['score']);
        $hits = [];
        foreach (array_slice($best, 0, 3) as $row) {
            if ($row['score'] < $best[0]['score'] * 0.55) break;
            $hits[] = ['surface'=>$row['surface'], 'key'=>$row['key']];
        }
        return $hits;
    }

    private function normalize(string $text): string
    {
        $text = strtr(mb_strtolower($text), ['ä'=>'ae','ö'=>'oe','ü'=>'ue','ß'=>'ss','é'=>'e']);
        return trim(preg_replace('/[^a-z0-9]+/', ' ', $text));
    }

    private function terms(string $text, array $ignore): array
    {
        $terms = [];
        foreach (explode(' ', $text) as $word) {
            if (!isset($ignore[$word]) && preg_match('/^(?:[a-z]{3,48}|ai|ki|qr)$/D', $word)) $terms[$word] = true;
        }
        return $terms;
    }

    /** A single typo in a longer word may match, but never guess between equally close topics. */
    private function correction(string $word, array $frequencies): ?string
    {
        $length = strlen($word);
        if ($length < 6) return null;
        $match = null;
        for ($i = 1; $i < $length; $i++) {
            $swapped = $word;
            $swapped[$i-1] = $word[$i];
            $swapped[$i] = $word[$i-1];
            if (isset($frequencies[$swapped])) {
                if ($match !== null) return null;
                $match = $swapped;
            }
        }
        foreach ($frequencies as $term => $_) {
            if (abs(strlen($term) - $length) > 1 || levenshtein($term, $word) !== 1) continue;
            if ($match !== null) return null;
            $match = $term;
        }
        return $match;
    }
}

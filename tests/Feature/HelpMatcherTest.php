<?php

namespace Tests\Feature;

use App\ClubUnio\Services\HelpMatcher;
use PHPUnit\Framework\TestCase;

final class HelpMatcherTest extends TestCase
{
    private function guides(string $locale): array
    {
        $guides = [];
        foreach (['web'=>82, 'app'=>46] as $surface=>$size) {
            $base = dirname(__DIR__, 2)."/lang/$locale/support-$surface-";
            $guides[$surface] = (require $base.'guides.php') + (require $base.'extra.php');
            self::assertCount($size, $guides[$surface]);
        }
        return $guides;
    }

    public function test_each_localized_guide_is_reachable_on_its_surface(): void
    {
        $matcher = new HelpMatcher();
        foreach (['de','en'] as $locale) {
            $guides = $this->guides($locale);
            foreach ($guides as $surface => $catalogue) {
                foreach ($catalogue as $key => $guide) {
                    $question = mb_strtoupper($guide['title']).'?';
                    self::assertSame([compact('surface','key')], $matcher->rank($question,$locale,$surface,$guides),
                        "$locale/$surface/$key");
                }
            }
        }
    }

    public function test_real_questions_and_typos_distinguish_related_topics(): void
    {
        $matcher = new HelpMatcher();
        foreach ([
            'de'=>[
                'Anmeldung'=>'login',
                'Ich habe mein Passwort vergessen.'=>'login',
                'Wie kann ich meine Spesen mit Beleg einreichen?'=>'expense',
                'Wie prüfe ich das Materialinventar?'=>'material_stocktaking',
                'Teamtraining vorbereiten'=>'training',
                'Training absagen'=>'training_changes',
                'Wie kann ich den Vereinsbus reservieren?'=>'reservations',
                'Chat-Übersetzung funktioniert nicht'=>'translation',
                'Wie uebersetze ich eine Nachricht im Chat?'=>'translation',
                'Wie kann ich meinen Verein wechseln?'=>'tenants',
                'Mein Konto löschen'=>'privacy_requests',
                'Wie aktiviere ich Push-Benachrichtigungen?'=>'push',
                'Wo finde ich die Schluesselbox?'=>'keyboxes',
                'Anmedlung geht nicht'=>'login',
            ],
            'en'=>[
                'I cannot log in'=>'login',
                'I forgot my passwrod'=>'login',
                'How do I upload a receipt?'=>'expense',
                'Equipment inventory'=>'material_stocktaking',
                'Team training'=>'training',
                'Cancel a training session'=>'training_changes',
                'Where can I book the bus?'=>'reservations',
                'Can I translate a chat message?'=>'translation',
                'How do I delete my account?'=>'privacy_requests',
            ],
        ] as $locale=>$questions) {
            $guides = $this->guides($locale);
            foreach ($questions as $question=>$key) {
                $hits = $matcher->rank($question,$locale,'web',$guides);
                self::assertSame($key,$hits[0]['key'] ?? null,$question);
                self::assertLessThanOrEqual(3,count($hits));
                self::assertCount(count($hits),array_unique(array_column($hits,'key')));
            }
        }
    }

    public function test_only_supplied_rows_are_ranked_and_detail_breaks_a_tie(): void
    {
        $matcher = new HelpMatcher();
        $guides = $this->guides('de');
        self::assertSame('app',$matcher->rank('Passwort','de','app',$guides)[0]['surface']);
        self::assertSame('web',$matcher->rank('Passwort im Browser','de','app',$guides)[0]['surface']);
        unset($guides['web']['login']);
        self::assertSame('app',$matcher->rank('Passwort','de','web',$guides)[0]['surface']);
        unset($guides['app']['login']);
        self::assertSame([],$matcher->rank('Passwort','de','web',$guides));
        $row = ['title'=>'Equipment guide','intro'=>'','steps'=>[],'notes'=>[]];
        $guides = ['app'=>['first'=>$row,'second'=>array_replace($row,['notes'=>['Tournament shirts']])]];
        self::assertSame('second',$matcher->rank('equipment shirts','en','web',$guides)[0]['key']);
        self::assertSame([],$matcher->rank('equipment shirts','fr','web',$guides));
    }

    public function test_noise_and_unrelated_requests_do_not_trigger_guesses(): void
    {
        $matcher = new HelpMatcher();
        foreach ([
            'de'=>['', '123 ???', 'Das ist ein Test', 'Ich brauche Hilfe', 'Die App funktioniert nicht', 'Wie kann ich einen Flug buchen?',
                'Mein Drucker ist kaputt', 'Was ist das Wetter heute?', 'Es gibt ein Problem beim Speichern.'],
            'en'=>['hello', 'What is the weather like?', 'I need help', 'Error code 404', 'Can I book a flight?'],
        ] as $locale=>$questions) {
            $guides = $this->guides($locale);
            foreach ($questions as $question) {
                self::assertSame([],$matcher->rank($question,$locale,'web',$guides),$question);
            }
        }
    }
}

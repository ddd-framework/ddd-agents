<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\OwnerFacingTexts;

use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationScheduleRunSummary;
use DDD\Domain\AI\Services\Conversations\AIConversationRunClaimsService;

/**
 * The texts the package writes into a conversation in the agent's name, outside the model's own answer, with their
 * translations: the key of each is its English source text, which
 * {@see \DDD\Domain\AI\Services\Conversations\AgentOwnerFacingTextTranslationService::translateOwnerFacingText()} looks
 * up in the application's translations. `app:agent:owner-facing-text-translations` creates them as app translation keys
 * and INFORMAL values BY KEY STRING (ids differ between databases). A text without an entry here is shown in English.
 *
 * Holds: the text after the owner stopped a running turn, the short text after a stop before the turn did any step, and
 * the outcome line of a stopped run in the run history of a schedule.
 */
class AgentOwnerFacingTextCatalog
{
    /** @var string The text the conversation shows after the owner stopped a running turn */
    public const string KEY_TURN_STOPPED_BY_OWNER = AIConversationRunClaimsService::STOPPED_BY_OWNER_REPLY;

    /** @var string The text the conversation shows after the owner stopped a turn before it did any step */
    public const string KEY_TURN_STOPPED_BEFORE_ANY_STEP = AIConversationRunClaimsService::STOPPED_BEFORE_ANY_STEP_REPLY;

    /** @var string The outcome a schedule's run history shows for a run that was stopped while it ran */
    public const string KEY_SCHEDULE_RUN_STOPPED = AIConversationScheduleRunSummary::STOPPED_RUN_OUTCOME;

    /** @var string[] key => translation hint (written when the key is created) */
    public const array HINTS = [
        self::KEY_TURN_STOPPED_BY_OWNER => 'Chat message of the AI assistant, written by the platform in the assistant\'s name after the user pressed the stop button while the assistant was working: the assistant says that it stopped at the user\'s request, that a step which was already running may still have been carried out, and asks whether to continue or do something else. First person, friendly, informal, three short sentences.',
        self::KEY_TURN_STOPPED_BEFORE_ANY_STEP => 'Chat message of the AI assistant, written by the platform in the assistant\'s name after the user pressed the stop button before the assistant had done anything: it only says that it stopped. One word or a very short sentence, neutral, no person addressed.',
        self::KEY_SCHEDULE_RUN_STOPPED => 'Outcome line in the run history of a scheduled task of the AI assistant: this run was stopped by a person while it was still working, so it has no result. One short neutral sentence, no person addressed.',
    ];

    /** @var string[][] key => language code => INFORMAL value */
    public const array VALUES = [
        self::KEY_TURN_STOPPED_BY_OWNER => [
            'en' => 'I stopped here at your request. A step that was already running may still have taken effect. Tell me if I should continue or do something else.',
            'de' => 'Ich habe hier auf deinen Wunsch gestoppt. Ein Schritt, der schon lief, kann trotzdem noch gewirkt haben. Sag mir, ob ich weitermachen oder etwas anderes tun soll.',
            'bg' => 'Спрях тук по твое искане. Стъпка, която вече се изпълняваше, може все пак да е имала ефект. Кажи ми дали да продължа, или да направя нещо друго.',
            'cs' => 'Na tvou žádost jsem se tady zastavil. Krok, který už běžel, se přesto mohl provést. Napiš mi, jestli mám pokračovat, nebo udělat něco jiného.',
            'es' => 'Me he detenido aquí porque me lo has pedido. Es posible que un paso que ya estaba en marcha se haya ejecutado igualmente. Dime si quieres que continúe o que haga otra cosa.',
            'fr' => 'Je me suis arrêté ici à ta demande. Une étape déjà en cours a peut-être quand même été exécutée. Dis-moi si je dois continuer ou faire autre chose.',
            'hr' => 'Zaustavio sam se ovdje na tvoj zahtjev. Korak koji je već bio u tijeku možda se ipak izvršio. Reci mi trebam li nastaviti ili učiniti nešto drugo.',
            'hu' => 'A kérésedre itt megálltam. Egy már futó lépés ettől még végbemehetett. Írd meg, hogy folytassam-e, vagy mást csináljak.',
            'it' => 'Mi sono fermato qui su tua richiesta. Un passaggio già in corso potrebbe comunque essere stato eseguito. Dimmi se devo continuare o fare qualcos\'altro.',
            'lb' => 'Ech hunn op däi Wonsch hei opgehalen. E Schrëtt, dee scho gelaf ass, kann trotzdeem nach gewierkt hunn. So mir, ob ech weidermaachen oder eppes anescht maache soll.',
            'pl' => 'Zatrzymałem się tutaj na Twoją prośbę. Krok, który był już w toku, mógł mimo to zostać wykonany. Daj znać, czy mam kontynuować, czy zrobić coś innego.',
            'ro' => 'M-am oprit aici la cererea ta. Un pas care era deja în desfășurare este posibil să se fi executat totuși. Spune-mi dacă să continui sau să fac altceva.',
            'sk' => 'Na tvoju žiadosť som sa tu zastavil. Krok, ktorý už bežal, sa napriek tomu mohol vykonať. Napíš mi, či mám pokračovať, alebo urobiť niečo iné.',
            'sl' => 'Na tvojo zahtevo sem se tukaj ustavil. Korak, ki je že tekel, se je morda vseeno izvedel. Povej mi, ali naj nadaljujem ali naredim kaj drugega.',
        ],
        self::KEY_TURN_STOPPED_BEFORE_ANY_STEP => [
            'en' => 'Stopped.',
            'de' => 'Gestoppt.',
            'bg' => 'Спряно.',
            'cs' => 'Zastaveno.',
            'es' => 'Detenido.',
            'fr' => 'Arrêté.',
            'hr' => 'Zaustavljeno.',
            'hu' => 'Leállítva.',
            'it' => 'Interrotto.',
            'lb' => 'Gestoppt.',
            'pl' => 'Zatrzymano.',
            'ro' => 'Oprit.',
            'sk' => 'Zastavené.',
            'sl' => 'Ustavljeno.',
        ],
        self::KEY_SCHEDULE_RUN_STOPPED => [
            'en' => 'Stopped before the run finished.',
            'de' => 'Gestoppt, bevor der Lauf fertig war.',
            'bg' => 'Спряно, преди изпълнението да приключи.',
            'cs' => 'Zastaveno před dokončením běhu.',
            'es' => 'Detenido antes de que terminara la ejecución.',
            'fr' => 'Arrêté avant la fin de l\'exécution.',
            'hr' => 'Zaustavljeno prije završetka izvođenja.',
            'hu' => 'Leállítva, mielőtt a futás befejeződött.',
            'it' => 'Interrotto prima della fine dell\'esecuzione.',
            'lb' => 'Gestoppt, ier de Laf fäerdeg war.',
            'pl' => 'Zatrzymano przed zakończeniem przebiegu.',
            'ro' => 'Oprit înainte ca rularea să se termine.',
            'sk' => 'Zastavené pred dokončením behu.',
            'sl' => 'Ustavljeno, preden se je izvajanje končalo.',
        ],
    ];
}

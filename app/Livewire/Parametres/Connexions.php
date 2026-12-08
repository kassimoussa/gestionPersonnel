<?php

namespace App\Livewire\Parametres;

use App\Mail\MessageDeTest;
use App\Models\ParametresApplication;
use App\Services\Parametres\ConfigurationDesConnexions;
use App\Services\Pointages\Synchronisation\ClientBioTime;
use App\Services\Pointages\Synchronisation\ErreurPointeuse;
use App\Services\Pointages\Synchronisation\SourcePointeuse;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Throwable;

/**
 * Connexions de l'application (administrateur) : la pointeuse (ZKBio Time) et la messagerie (SMTP). Ces réglages
 * s'ajoutaient au fichier .env du serveur ; ils se saisissent ici et priment sur lui. Chaque connexion se teste
 * avec les valeurs du formulaire, avant ou sans les enregistrer.
 *
 * Les mots de passe enregistrés ne reviennent jamais dans la page : un champ vide les conserve.
 */
#[Layout('layouts.app')]
class Connexions extends Component
{
    // Pointeuse
    public bool $pointeuse_active = false;

    public string $pointeuse_url = '';

    public string $pointeuse_utilisateur = '';

    public string $pointeuse_mot_de_passe = '';

    public bool $pointeuse_verifier_ssl = true;

    public ?string $retourPointeuse = null;

    public bool $retourPointeuseEnErreur = false;

    // Messagerie
    public string $courriel_serveur = '';

    public string $courriel_port = '';

    public string $courriel_utilisateur = '';

    public string $courriel_mot_de_passe = '';

    public string $courriel_expediteur_adresse = '';

    public string $courriel_expediteur_nom = '';

    public ?string $retourMessagerie = null;

    public bool $retourMessagerieEnErreur = false;

    public function mount(): void
    {
        $this->autoriser();

        $parametres = ParametresApplication::courants();

        // Valeur de l'écran, sinon celle du fichier .env : l'administrateur voit ce qui est réellement en service.
        $this->pointeuse_active = $parametres->pointeuse_active !== null
            ? (bool) $parametres->pointeuse_active
            : (bool) config('pointeuse.synchronisation.active');
        $this->pointeuse_url = (string) ($parametres->pointeuse_url ?: config('pointeuse.synchronisation.url'));
        $this->pointeuse_utilisateur = (string) ($parametres->pointeuse_utilisateur ?: config('pointeuse.synchronisation.utilisateur'));
        $this->pointeuse_verifier_ssl = $parametres->pointeuse_verifier_ssl !== null
            ? (bool) $parametres->pointeuse_verifier_ssl
            : (bool) config('pointeuse.synchronisation.verifier_ssl', true);

        $this->courriel_serveur = (string) ($parametres->courriel_serveur ?: config('mail.mailers.smtp.host'));
        $this->courriel_port = (string) ($parametres->courriel_port ?: config('mail.mailers.smtp.port'));
        $this->courriel_utilisateur = (string) ($parametres->courriel_utilisateur ?: config('mail.mailers.smtp.username'));
        $this->courriel_expediteur_adresse = (string) ($parametres->courriel_expediteur_adresse ?: config('mail.from.address'));
        $this->courriel_expediteur_nom = (string) ($parametres->courriel_expediteur_nom ?: config('mail.from.name'));
    }

    public function render()
    {
        return view('livewire.parametres.connexions', [
            'motDePassePointeuseEnregistre' => $this->motDePasseEnregistre('pointeuse_mot_de_passe', 'pointeuse.synchronisation.mot_de_passe'),
            'motDePasseMessagerieEnregistre' => $this->motDePasseEnregistre('courriel_mot_de_passe', 'mail.mailers.smtp.password'),
            'utilisateurCourriel' => auth()->user()->email,
        ]);
    }

    public function enregistrerLaPointeuse(): void
    {
        $this->autoriser();

        $this->pointeuse_url = rtrim(trim($this->pointeuse_url), '/');
        $this->pointeuse_utilisateur = trim($this->pointeuse_utilisateur);
        $parametres = ParametresApplication::courants();

        $this->validate([
            'pointeuse_active' => ['boolean'],
            'pointeuse_url' => [Rule::requiredIf($this->pointeuse_active), 'nullable', 'url:http,https', 'max:255'],
            'pointeuse_utilisateur' => [Rule::requiredIf($this->pointeuse_active), 'nullable', 'string', 'max:255'],
            'pointeuse_mot_de_passe' => [
                Rule::requiredIf($this->pointeuse_active && ! $this->motDePasseEnregistre('pointeuse_mot_de_passe', 'pointeuse.synchronisation.mot_de_passe')),
                'nullable', 'string', 'max:255',
            ],
            'pointeuse_verifier_ssl' => ['boolean'],
        ], [
            'pointeuse_url.url' => "L'adresse doit commencer par http:// ou https://, par exemple http://192.168.0.28:8081.",
            'pointeuse_url.required' => "Indiquez l'adresse du logiciel de la pointeuse pour activer la synchronisation.",
            'pointeuse_utilisateur.required' => 'Indiquez le compte de connexion pour activer la synchronisation.',
            'pointeuse_mot_de_passe.required' => 'Indiquez le mot de passe pour activer la synchronisation.',
        ]);

        $attributs = [
            'pointeuse_active' => $this->pointeuse_active,
            'pointeuse_url' => $this->pointeuse_url ?: null,
            'pointeuse_utilisateur' => $this->pointeuse_utilisateur ?: null,
            'pointeuse_verifier_ssl' => $this->pointeuse_verifier_ssl,
        ];

        if ($this->pointeuse_mot_de_passe !== '') {
            $attributs['pointeuse_mot_de_passe'] = $this->pointeuse_mot_de_passe;
        }

        $parametres->update($attributs);

        // Le jeton obtenu avec l'ancien compte ou l'ancienne adresse ne vaut plus rien.
        ClientBioTime::oublierLeJeton();

        $this->reset('pointeuse_mot_de_passe');
        $this->retourPointeuse = $this->pointeuse_active
            ? 'Réglages enregistrés : la synchronisation est active.'
            : 'Réglages enregistrés : la synchronisation est désactivée.';
        $this->retourPointeuseEnErreur = false;
    }

    public function testerLaPointeuse(): void
    {
        $this->autoriser();

        app(ConfigurationDesConnexions::class)->appliquerLaPointeuse(
            active: null,
            url: rtrim(trim($this->pointeuse_url), '/'),
            utilisateur: trim($this->pointeuse_utilisateur),
            motDePasse: $this->motDePasseSaisiOuEnregistre('pointeuse_mot_de_passe', $this->pointeuse_mot_de_passe),
            verifierSsl: $this->pointeuse_verifier_ssl,
        );

        ClientBioTime::oublierLeJeton();

        try {
            $passages = app(SourcePointeuse::class)->pointagesEntre(CarbonImmutable::today(), CarbonImmutable::now());
            $this->retourPointeuse = sprintf("Connexion réussie : %d passage(s) de badge aujourd'hui.", count($passages));
            $this->retourPointeuseEnErreur = false;
        } catch (ErreurPointeuse $erreur) {
            $this->retourPointeuse = $erreur->getMessage();
            $this->retourPointeuseEnErreur = true;
        } finally {
            // Ce jeton vient peut-être de valeurs non enregistrées : la synchronisation en obtient un à elle.
            ClientBioTime::oublierLeJeton();
        }
    }

    public function enregistrerLaMessagerie(): void
    {
        $this->autoriser();

        $this->nettoyerLaMessagerie();
        $donnees = $this->validate($this->reglesDeLaMessagerie(), $this->messagesDeLaMessagerie());

        $attributs = [
            'courriel_serveur' => $donnees['courriel_serveur'] ?: null,
            'courriel_port' => $donnees['courriel_port'] ?: null,
            'courriel_utilisateur' => $donnees['courriel_utilisateur'] ?: null,
            'courriel_expediteur_adresse' => $donnees['courriel_expediteur_adresse'] ?: null,
            'courriel_expediteur_nom' => $donnees['courriel_expediteur_nom'] ?: null,
        ];

        if ($this->courriel_mot_de_passe !== '') {
            $attributs['courriel_mot_de_passe'] = $this->courriel_mot_de_passe;
        }

        ParametresApplication::courants()->update($attributs);

        $this->reset('courriel_mot_de_passe');
        $this->retourMessagerie = 'Réglages de la messagerie enregistrés.';
        $this->retourMessagerieEnErreur = false;
    }

    public function envoyerUnCourrielDeTest(): void
    {
        $this->autoriser();

        $this->nettoyerLaMessagerie();
        $this->validate(
            array_merge($this->reglesDeLaMessagerie(), [
                'courriel_serveur' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9._-]+$/'],
                'courriel_port' => ['required', 'integer', 'between:1,65535'],
            ]),
            $this->messagesDeLaMessagerie(),
        );

        app(ConfigurationDesConnexions::class)->appliquerLaMessagerie(
            serveur: $this->courriel_serveur,
            port: (int) $this->courriel_port,
            utilisateur: $this->courriel_utilisateur,
            motDePasse: $this->motDePasseSaisiOuEnregistre('courriel_mot_de_passe', $this->courriel_mot_de_passe),
            expediteurAdresse: $this->courriel_expediteur_adresse,
            expediteurNom: $this->courriel_expediteur_nom,
        );

        // Un serveur qui ne répond pas ne doit pas retenir la page plus de quelques secondes.
        config(['mail.mailers.smtp.timeout' => 10]);

        $destinataire = auth()->user()->email;

        try {
            Mail::mailer('smtp')->to($destinataire)->send(new MessageDeTest);
            $this->retourMessagerie = "Courriel de test envoyé à {$destinataire}. Vérifiez qu'il est bien arrivé.";
            $this->retourMessagerieEnErreur = false;
        } catch (Throwable $erreur) {
            $this->retourMessagerie = "Le courriel de test n'a pas pu être envoyé : {$erreur->getMessage()}";
            $this->retourMessagerieEnErreur = true;
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function reglesDeLaMessagerie(): array
    {
        return [
            'courriel_serveur' => ['nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9._-]+$/'],
            'courriel_port' => [Rule::requiredIf(filled($this->courriel_serveur)), 'nullable', 'integer', 'between:1,65535'],
            'courriel_utilisateur' => ['nullable', 'string', 'max:255'],
            'courriel_mot_de_passe' => ['nullable', 'string', 'max:255'],
            'courriel_expediteur_adresse' => ['nullable', 'email', 'max:255'],
            'courriel_expediteur_nom' => ['nullable', 'string', 'max:150'],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function messagesDeLaMessagerie(): array
    {
        return [
            'courriel_serveur.required' => 'Indiquez le serveur de messagerie (SMTP).',
            'courriel_serveur.regex' => "Indiquez le nom ou l'adresse IP du serveur, sans http:// ni barre oblique.",
            'courriel_port.required' => 'Indiquez le port du serveur (587 en général, 465 pour une connexion SSL).',
            'courriel_port.between' => 'Le port doit être compris entre 1 et 65535.',
            'courriel_expediteur_adresse.email' => "L'adresse de l'expéditeur n'est pas valide.",
        ];
    }

    private function nettoyerLaMessagerie(): void
    {
        foreach (['courriel_serveur', 'courriel_port', 'courriel_utilisateur', 'courriel_expediteur_adresse', 'courriel_expediteur_nom'] as $champ) {
            $this->{$champ} = trim($this->{$champ});
        }
    }

    /**
     * Un mot de passe est « enregistré » s'il l'est dans l'écran ou, à défaut, dans le fichier .env.
     */
    private function motDePasseEnregistre(string $colonne, string $cleDeConfiguration): bool
    {
        return filled($this->motDePasseDeLaBase($colonne)) || filled(config($cleDeConfiguration));
    }

    /**
     * Le mot de passe saisi, sinon celui qui est enregistré dans l'écran (le fichier .env prend le relais en dernier).
     */
    private function motDePasseSaisiOuEnregistre(string $colonne, string $saisi): ?string
    {
        return $saisi !== '' ? $saisi : $this->motDePasseDeLaBase($colonne);
    }

    private function motDePasseDeLaBase(string $colonne): ?string
    {
        return rescue(fn () => ParametresApplication::courants()->{$colonne}, null);
    }

    private function autoriser(): void
    {
        abort_unless(auth()->user()->estAdmin(), 403);
    }
}

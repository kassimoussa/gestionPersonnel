<x-page titre="Connexions" sous-titre="La pointeuse et la messagerie de l'application. Ces réglages priment sur le fichier .env du serveur et s'appliquent immédiatement : testez chaque connexion avant de vous y fier.">
    <div class="grid max-w-3xl gap-6">
        <section class="panneau space-y-5">
            <div>
                <h2 class="panneau-titre">Pointeuse (ZKBio Time)</h2>
                <p class="panneau-sous-titre">L'application relit les pointages du logiciel de la pointeuse chaque minute. Sans cela, ils s'importent à la main depuis un fichier.</p>
            </div>

            <form wire:submit="enregistrerLaPointeuse" class="space-y-5">
                <x-interrupteur id="pointeuse_active" wire:model="pointeuse_active" titre="Synchronisation automatique" description="Quand elle est active, un voyant prévient ceux qui importent les pointages si la dernière lecture réussie date de trop longtemps." />
                @error('pointeuse_active') <p class="erreur">{{ $message }}</p> @enderror

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label for="pointeuse_url" class="etiquette">Adresse du logiciel</label>
                        <input id="pointeuse_url" type="text" wire:model="pointeuse_url" class="champ" placeholder="http://192.168.0.28:8081" autocomplete="off">
                        <p class="aide">Adresse et port du serveur ZKBio Time, que le serveur de l'application doit pouvoir joindre.</p>
                        @error('pointeuse_url') <p class="erreur">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="pointeuse_utilisateur" class="etiquette">Compte de connexion</label>
                        <input id="pointeuse_utilisateur" type="text" wire:model="pointeuse_utilisateur" class="champ" autocomplete="off">
                        <p class="aide">Un compte en lecture seule suffit.</p>
                        @error('pointeuse_utilisateur') <p class="erreur">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="pointeuse_mot_de_passe" class="etiquette">Mot de passe</label>
                        <input id="pointeuse_mot_de_passe" type="password" wire:model="pointeuse_mot_de_passe" class="champ" autocomplete="new-password" placeholder="{{ $motDePassePointeuseEnregistre ? '••••••••' : '' }}">
                        <p class="aide">{{ $motDePassePointeuseEnregistre ? 'Un mot de passe est enregistré : laissez vide pour le conserver.' : 'Chiffré avant d\'être enregistré.' }}</p>
                        @error('pointeuse_mot_de_passe') <p class="erreur">{{ $message }}</p> @enderror
                    </div>
                </div>

                <x-interrupteur id="pointeuse_verifier_ssl" wire:model="pointeuse_verifier_ssl" titre="Vérifier le certificat HTTPS" description="À décocher seulement pour un serveur interne en https dont le certificat est auto-signé. Sans effet pour une adresse en http://." />

                @if($retourPointeuse)
                    <div class="{{ $retourPointeuseEnErreur ? 'message-erreur' : 'message-succes' }}" role="status">{{ $retourPointeuse }}</div>
                @endif

                <div class="flex flex-wrap items-center gap-3">
                    <button type="submit" class="bouton-principal" wire:loading.attr="disabled" wire:target="enregistrerLaPointeuse, testerLaPointeuse">Enregistrer</button>
                    <button type="button" wire:click="testerLaPointeuse" class="bouton-secondaire" wire:loading.attr="disabled" wire:target="enregistrerLaPointeuse, testerLaPointeuse">Tester la connexion</button>
                    <span class="text-sm text-tertiaire" wire:loading wire:target="testerLaPointeuse">Connexion en cours…</span>
                </div>
            </form>
        </section>

        <section class="panneau space-y-5">
            <div>
                <h2 class="panneau-titre">Messagerie (SMTP)</h2>
                <p class="panneau-sous-titre">Sert aux courriels de l'application, comme la réinitialisation d'un mot de passe oublié.</p>
            </div>

            <form wire:submit="enregistrerLaMessagerie" class="space-y-5">
                <div class="grid gap-4 sm:grid-cols-3">
                    <div class="sm:col-span-2">
                        <label for="courriel_serveur" class="etiquette">Serveur</label>
                        <input id="courriel_serveur" type="text" wire:model="courriel_serveur" class="champ" placeholder="smtp.exemple.com" autocomplete="off">
                        @error('courriel_serveur') <p class="erreur">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="courriel_port" class="etiquette">Port</label>
                        <input id="courriel_port" type="text" inputmode="numeric" wire:model="courriel_port" class="champ" placeholder="587" autocomplete="off">
                        <p class="aide">587 ou 25 (STARTTLS), 465 (SSL).</p>
                        @error('courriel_port') <p class="erreur">{{ $message }}</p> @enderror
                    </div>
                    <div class="sm:col-span-3 sm:grid sm:grid-cols-2 sm:gap-4">
                        <div>
                            <label for="courriel_utilisateur" class="etiquette">Utilisateur</label>
                            <input id="courriel_utilisateur" type="text" wire:model="courriel_utilisateur" class="champ" autocomplete="off">
                            <p class="aide">Vide pour un serveur interne sans authentification.</p>
                            @error('courriel_utilisateur') <p class="erreur">{{ $message }}</p> @enderror
                        </div>
                        <div class="mt-4 sm:mt-0">
                            <label for="courriel_mot_de_passe" class="etiquette">Mot de passe</label>
                            <input id="courriel_mot_de_passe" type="password" wire:model="courriel_mot_de_passe" class="champ" autocomplete="new-password" placeholder="{{ $motDePasseMessagerieEnregistre ? '••••••••' : '' }}">
                            <p class="aide">{{ $motDePasseMessagerieEnregistre ? 'Un mot de passe est enregistré : laissez vide pour le conserver.' : 'Chiffré avant d\'être enregistré.' }}</p>
                            @error('courriel_mot_de_passe') <p class="erreur">{{ $message }}</p> @enderror
                        </div>
                    </div>
                    <div class="sm:col-span-2">
                        <label for="courriel_expediteur_adresse" class="etiquette">Adresse de l'expéditeur</label>
                        <input id="courriel_expediteur_adresse" type="email" wire:model="courriel_expediteur_adresse" class="champ" placeholder="rh@exemple.com">
                        @error('courriel_expediteur_adresse') <p class="erreur">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="courriel_expediteur_nom" class="etiquette">Nom de l'expéditeur</label>
                        <input id="courriel_expediteur_nom" type="text" wire:model="courriel_expediteur_nom" class="champ">
                        @error('courriel_expediteur_nom') <p class="erreur">{{ $message }}</p> @enderror
                    </div>
                </div>

                @if($retourMessagerie)
                    <div class="{{ $retourMessagerieEnErreur ? 'message-erreur' : 'message-succes' }}" role="status">{{ $retourMessagerie }}</div>
                @endif

                <div class="flex flex-wrap items-center gap-3">
                    <button type="submit" class="bouton-principal" wire:loading.attr="disabled" wire:target="enregistrerLaMessagerie, envoyerUnCourrielDeTest">Enregistrer</button>
                    <button type="button" wire:click="envoyerUnCourrielDeTest" class="bouton-secondaire" wire:loading.attr="disabled" wire:target="enregistrerLaMessagerie, envoyerUnCourrielDeTest">Envoyer un courriel de test</button>
                    <span class="text-sm text-tertiaire" wire:loading wire:target="envoyerUnCourrielDeTest">Envoi en cours…</span>
                </div>
                <p class="aide">Le courriel de test part vers votre adresse, {{ $utilisateurCourriel }}, avec les valeurs ci-dessus, même si vous ne les avez pas encore enregistrées.</p>
            </form>
        </section>
    </div>
</x-page>

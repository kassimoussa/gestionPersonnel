<?php

use App\Enums\Droit;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Chaque ancien droit devient les droits par module qui donnent exactement les mêmes accès : les comptes
     * existants ne perdent rien et ne gagnent rien, l'administrateur affine ensuite compte par compte. « Consulter
     * les dossiers » ouvrait aussi la fiche détaillée, « gérer les fiches » créait, modifiait, désactivait et
     * supprimait : ces comptes reçoivent donc les droits séparés correspondants.
     *
     * @var array<string, string[]>
     */
    private const CONVERSIONS = [
        'personnel.consulter' => ['personnel.consulter', 'personnel.fiche'],
        'personnel.gerer' => [
            'personnel.consulter', 'personnel.fiche', 'personnel.creer', 'personnel.modifier', 'personnel.desactiver',
            'personnel.supprimer', 'personnel.attestation-travail', 'antennes.gerer',
        ],
        'personnel.donnees-sensibles' => [
            'personnel.donnees-sensibles', 'personnel.consulter', 'personnel.fiche', 'personnel.pieces', 'personnel.discipline',
        ],
        'contrats.gerer' => ['contrats.consulter', 'contrats.creer', 'contrats.modifier', 'contrats.supprimer'],
        'conges.saisir-pour-autrui' => ['conges.saisir-pour-autrui', 'conges.consulter', 'personnel.consulter'],
        'conges.attestation' => ['conges.attestation', 'conges.consulter', 'personnel.consulter'],
        'presence.consulter' => ['presence.consulter', 'personnel.consulter'],
        'presence.saisir' => ['presence.saisir', 'presence.justificatifs', 'personnel.consulter'],
        'paie.preparer' => ['paie.preparer', 'paie.consulter'],
        'paie.valider' => ['paie.valider', 'paie.consulter'],
    ];

    /** Les droits qui n'existent plus : ils sont remplacés par les droits par module. */
    private const DROITS_SUPPRIMES = ['personnel.gerer', 'contrats.gerer'];

    public function up(): void
    {
        $ids = $this->creerLeCatalogue();

        foreach ([
            [$this->table('model_has_permissions'), ['model_type', config('permission.column_names.model_morph_key', 'model_id')]],
            [$this->table('role_has_permissions'), ['role_id']],
        ] as [$table, $colonnes]) {
            foreach (DB::table($table)->whereIn('permission_id', $this->idsDesAnciensDroits())->get() as $attribution) {
                $nom = DB::table($this->table('permissions'))->where('id', $attribution->permission_id)->value('name');

                foreach (self::CONVERSIONS[$nom] ?? [] as $nouveau) {
                    $porteur = array_combine($colonnes, array_map(fn (string $colonne) => $attribution->{$colonne}, $colonnes));
                    DB::table($table)->updateOrInsert(['permission_id' => $ids[$nouveau], ...$porteur]);
                }
            }
        }

        // L'administrateur possède tous les droits du nouveau catalogue.
        $adminId = DB::table($this->table('roles'))->where('name', 'admin')->where('guard_name', 'web')->value('id');

        if ($adminId !== null) {
            foreach ($ids as $permissionId) {
                DB::table($this->table('role_has_permissions'))->updateOrInsert(['permission_id' => $permissionId, 'role_id' => $adminId]);
            }
        }

        $this->supprimer(self::DROITS_SUPPRIMES);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        throw new RuntimeException('Les droits par module ne se reconvertissent pas en anciens droits : restaurez une sauvegarde.');
    }

    /**
     * @return array<string, int> identifiant de chaque droit du catalogue, indexé par sa valeur
     */
    private function creerLeCatalogue(): array
    {
        $ids = [];

        foreach (Droit::valeurs() as $valeur) {
            $ids[$valeur] = DB::table($this->table('permissions'))->where('name', $valeur)->where('guard_name', 'web')->value('id')
                ?? DB::table($this->table('permissions'))->insertGetId([
                    'name' => $valeur, 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now(),
                ]);
        }

        return $ids;
    }

    /**
     * Les droits à convertir qui existent dans la base (ceux qui portent un autre nom ne sont pas touchés).
     *
     * @return int[]
     */
    private function idsDesAnciensDroits(): array
    {
        return DB::table($this->table('permissions'))
            ->whereIn('name', array_keys(self::CONVERSIONS))
            ->where('guard_name', 'web')
            ->pluck('id')
            ->all();
    }

    /**
     * @param  string[]  $noms
     */
    private function supprimer(array $noms): void
    {
        $ids = DB::table($this->table('permissions'))->whereIn('name', $noms)->where('guard_name', 'web')->pluck('id');

        if ($ids->isNotEmpty()) {
            DB::table($this->table('model_has_permissions'))->whereIn('permission_id', $ids)->delete();
            DB::table($this->table('role_has_permissions'))->whereIn('permission_id', $ids)->delete();
            DB::table($this->table('permissions'))->whereIn('id', $ids)->delete();
        }
    }

    private function table(string $nom): string
    {
        return config("permission.table_names.{$nom}", $nom);
    }
};

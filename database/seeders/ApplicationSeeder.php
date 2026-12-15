<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ApplicationSeeder extends Seeder
{
    public function run(): void
    {
        $categories = ['Communication', 'Collaboration', 'Gestion de projets', 'Création graphique', 'Intelligence artificielle', 'Sécurité', 'Ressources humaines', 'Administration', 'Informatique', 'Autres'];
        foreach ($categories as $index => $name) {
            $ids[$index] = DB::table('application_categories')->insertGetId(compact('name'));
        }
        $entries = [
            ['Vault52', 'vault52.socrate.paris', 5, 'Accéder au coffre-fort de mots de passe.'],
            ['Gmail', 'mail.google.com', 0, 'Consulter et envoyer des e-mails.'],
            ['Google Drive', 'drive.google.com', 1, 'Stocker et partager des fichiers.'],
            ['Google Agenda', 'calendar.google.com', 1, 'Organiser les rendez-vous et les réunions.'],
            ['Google Meet', 'meet.google.com', 0, 'Rejoindre une visioconférence.'],
            ['Google Docs', 'docs.google.com', 1, 'Rédiger des documents à plusieurs.'],
            ['Google Sheets', 'sheets.google.com', 1, 'Créer et partager des feuilles de calcul.'],
            ['Google Slides', 'slides.google.com', 1, 'Préparer une présentation.'],
            ['Furious', null, 2, 'Piloter les projets de l’agence.'],
        ];
        foreach ($entries as $position => [$name,$host,$category,$description]) {
            DB::table('applications')->insert(compact('name', 'description', 'position') + ['category_id' => $ids[$category], 'url' => $host ? 'https://'.$host : null, 'visibility' => 'group', 'status' => $host ? 'published' : 'draft', 'favicon' => (bool) $host, 'created_at' => now(), 'updated_at' => now()]);
        }
    }
}

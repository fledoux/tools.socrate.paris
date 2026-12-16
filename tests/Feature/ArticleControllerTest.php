<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\Article;
use App\Models\Group;
use App\Models\User;
use App\Services\ArticleContent;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ArticleControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->groups()->attach(Group::where('slug', Group::ADMIN)->firstOrFail());

        return $user;
    }

    public function test_admins_can_select_and_remove_multiple_dashboard_articles_without_republishing_them(): void
    {
        $admin = $this->admin();
        $reader = User::factory()->create();
        $first = Article::factory()->create(['shared' => true, 'title' => 'Accès distant', 'updated_at' => now()->subDay()]);
        $second = Article::factory()->create(['shared' => true, 'title' => 'Imprimantes']);
        $url = route('knowledge.featured.update');

        $this->actingAs($reader)->get(route('dashboard'))->assertOk()->assertDontSeeText('Documentation à la une');
        $this->actingAs($admin)->get(route('dashboard'))->assertOk()->assertSeeText('Documentation à la une')
            ->assertSee('action="'.$url.'"', false)->assertSee('name="articles[]" value="'.$first->id.'"', false);
        $this->put($url, ['articles' => [$second->id, $first->id]])->assertRedirect(route('dashboard'));
        $this->get(route('dashboard'))->assertSee('name="articles[]" value="'.$first->id.'" checked', false);
        $this->assertSame($first->updated_at->timestamp, $first->fresh()->updated_at->timestamp);
        $this->assertSame(1, $first->fresh()->version);

        $this->actingAs($reader)->get(route('dashboard'))->assertOk()
            ->assertSeeTextInOrder(['Documentation à la une', 'Accès distant', 'Imprimantes'])
            ->assertSee('href="'.route('knowledge.show', $first).'"', false)->assertDontSee($url);
        $this->actingAs($admin)->put($url, ['articles' => [$second->id]])->assertRedirect(route('dashboard'));
        $this->actingAs($reader)->get(route('dashboard'))->assertDontSeeText('Accès distant')->assertSeeText('Imprimantes');
        $this->actingAs($admin)->put($url)->assertRedirect(route('dashboard'));
        $this->actingAs($reader)->get(route('dashboard'))->assertDontSeeText('Documentation à la une');
    }

    public function test_dashboard_selection_excludes_private_and_archived_articles_and_rejects_non_admins(): void
    {
        $admin = $this->admin();
        $featured = Article::factory()->create(['shared' => true, 'featured_on_dashboard' => true]);
        $private = Article::factory()->create(['user_id' => $admin->id, 'title' => 'Note privée']);
        $archived = Article::factory()->create(['shared' => true, 'archived' => true, 'title' => 'Ancienne procédure']);
        $url = route('knowledge.featured.update');

        $this->put($url)->assertRedirect(route('dashboard'));
        $this->actingAs(User::factory()->create())->put($url)->assertForbidden();
        $this->actingAs($admin)->get(route('dashboard'))->assertOk()->assertDontSeeText('Note privée')->assertDontSeeText('Ancienne procédure');
        $this->put($url, ['articles' => [$private->id]])->assertSessionHasErrors('articles');
        $this->put($url, ['articles' => [$archived->id]])->assertSessionHasErrors('articles');
        $this->assertTrue($featured->refresh()->featured_on_dashboard);
        $this->assertFalse($private->refresh()->featured_on_dashboard);
        $this->assertFalse($archived->refresh()->featured_on_dashboard);
    }

    public function test_dashboard_articles_follow_inherited_group_access_and_leave_the_selection_on_archive(): void
    {
        $group = Group::factory()->create(['knowledge_only' => true]);
        $reader = User::factory()->create();
        $parent = Article::factory()->create(['shared' => true]);
        $parent->groups()->attach($group);
        $child = Article::factory()->create(['shared' => true, 'parent_id' => $parent->id, 'featured_on_dashboard' => true, 'title' => 'Procédure réservée']);

        $this->actingAs($reader)->get(route('dashboard'))->assertOk()
            ->assertDontSeeText('Documentation à la une')->assertDontSeeText($child->title)->assertDontSee(route('knowledge.show', $child));
        $group->users()->attach($reader);
        $this->get(route('dashboard'))->assertOk()->assertSeeText($child->title);
        $this->actingAs($this->admin())->patch(route('knowledge.archive', $child), ['version' => 1])->assertRedirect();
        $this->assertFalse($child->refresh()->featured_on_dashboard);
        $this->actingAs($reader)->get(route('dashboard'))->assertDontSeeText($child->title);
    }

    public function test_shared_articles_display_the_support_module_without_configuration(): void
    {
        $article = Article::factory()->create(['shared' => true, 'title' => 'compta']);
        Article::factory()->create(['shared' => true, 'parent_id' => $article->id]);

        $this->actingAs($this->admin())->get(route('knowledge.show', $article))->assertOk()
            ->assertSeeInOrder(['aria-controls="article-support" aria-expanded="false"', 'Poser une question au support', 'Visualiser', 'Sous-articles', '</article>', '<dialog id="article-support"', 'Question au support',
                route('support-request.history'), 'Mes demandes', 'value="compta"', 'Votre question', 'Pièces jointes', 'Envoyer ma question', '</dialog>'], false)
            ->assertDontSee('<dialog open', false);
        $this->get(route('knowledge.read', $article))->assertOk()
            ->assertDontSeeText('Poser une question au support')
            ->assertDontSee('id="article-support"', false)
            ->assertDontSee(route('support-request.history'));
        $this->get(route('knowledge.edit', $article))->assertOk()->assertDontSee('id="article-support"', false);
    }

    public function test_admins_can_feature_an_article_from_its_preferences_and_uncheck_it_on_publication(): void
    {
        $admin = $this->admin();
        $reader = User::factory()->create();
        $fields = ['title' => 'Guide de connexion', 'shared' => 1, 'featured_on_dashboard' => 1, 'original_featured_on_dashboard' => 0];
        $this->actingAs($admin)->get(route('knowledge.create', ['shared' => 1]))->assertOk()
            ->assertSeeTextInOrder(['Article parent', 'Titre du menu', 'Mettre à la une sur le tableau de bord', 'Qui peut lire cet article ?']);
        $draft = $this->postJson(route('knowledge.store'), ['intent' => 'draft'] + $fields)->assertOk()->json();
        $this->get($draft['url'])->assertOk()->assertSee('name="featured_on_dashboard" value="1" checked', false);
        $this->actingAs($reader)->get(route('dashboard'))->assertDontSeeText('Guide de connexion');

        $this->actingAs($admin)->post(route('knowledge.store'), [
            'intent' => 'publish', 'draft_id' => $draft['id'], 'draft_version' => $draft['version'],
            'title' => $fields['title'], 'shared' => 1,
        ])->assertSessionHasNoErrors();
        $article = Article::firstOrFail();
        $this->get(route('knowledge.edit', $article))->assertOk()
            ->assertSee('fa-pen-to-square small text-warning"', false)
            ->assertSee('name="featured_on_dashboard" value="1" checked', false);

        $url = route('knowledge.update', $article);
        $revision = ['title' => $article->title, 'version' => 1, 'featured_on_dashboard' => 0, 'original_featured_on_dashboard' => 1];
        $draft = $this->putJson($url, ['intent' => 'draft'] + $revision)->assertOk()->json();
        $this->get($draft['url'])->assertOk()->assertDontSee('name="featured_on_dashboard" value="1" checked', false);
        $this->actingAs($reader)->get(route('dashboard'))->assertSeeText($article->title);
        $this->actingAs($admin)->put($url, [
            'intent' => 'publish', 'draft_id' => $draft['id'], 'draft_version' => $draft['version'],
        ] + $revision)->assertRedirect(route('knowledge.show', $article));
        $this->actingAs($reader)->get(route('dashboard'))->assertDontSeeText($article->title);
    }

    public function test_publishing_an_unchanged_preference_preserves_a_new_dashboard_selection(): void
    {
        $article = Article::factory()->create(['shared' => true]);
        $fields = ['title' => $article->title, 'version' => 1, 'original_featured_on_dashboard' => 0, 'featured_on_dashboard' => 0];
        $url = route('knowledge.update', $article);
        $draft = $this->actingAs($this->admin())->putJson($url, ['intent' => 'draft'] + $fields)->assertOk()->json();
        $this->put(route('knowledge.featured.update'), ['articles' => [$article->id]])->assertRedirect(route('dashboard'));

        $this->get($draft['url'])->assertOk()->assertSee('name="featured_on_dashboard" value="1" checked', false);
        $this->put($url, ['intent' => 'publish', 'draft_id' => $draft['id'], 'draft_version' => $draft['version']] + $fields)
            ->assertRedirect(route('knowledge.show', $article));
        $this->assertTrue($article->refresh()->featured_on_dashboard);
    }

    public function test_private_articles_cannot_be_featured_from_the_editor(): void
    {
        $admin = $this->admin();
        $private = Article::factory()->create(['user_id' => $admin->id]);
        $this->actingAs($admin)->get(route('knowledge.edit', $private))->assertOk()->assertDontSee('name="featured_on_dashboard"', false);
        $this->putJson(route('knowledge.update', $private), ['version' => 1, 'title' => $private->title, 'featured_on_dashboard' => 1])
            ->assertJsonValidationErrors('featured_on_dashboard');
        $this->actingAs(User::factory()->create())->get(route('knowledge.create'))->assertOk()
            ->assertDontSee('name="featured_on_dashboard"', false);
        $this->postJson(route('knowledge.store'), ['title' => 'Note', 'shared' => 1, 'featured_on_dashboard' => 1])->assertForbidden();
    }

    public function test_private_articles_are_hidden_from_everyone_else_including_administrators(): void
    {
        $this->get(route('knowledge.index'))->assertRedirect(route('dashboard'));
        $owner = User::factory()->create();
        $this->actingAs($owner)->get(route('dashboard'))->assertSeeText('Base de connaissances');
        $this->get(route('knowledge.index'))->assertOk()->assertSeeText('Nouvel article');
        $this->get(route('knowledge.create'))->assertOk()->assertSeeText('Enregistrer');
        $app = Application::where('name', 'Gmail')->firstOrFail();
        $this->post(route('knowledge.store'), ['title' => 'Mémo personnel', 'body' => 'Confidentiel', 'position' => 1, 'applications' => [$app->id]])->assertSessionHasNoErrors();
        $article = Article::firstOrFail();
        $this->get(route('knowledge.show', $article))->assertOk()->assertSeeText('Confidentiel')->assertSeeText('Gmail')
            ->assertDontSee('aria-label="Article publié"', false);
        $this->get(route('knowledge.edit', $article))->assertOk()->assertSee('aria-label="Édition en cours"', false);
        $this->get(route('applications.index'))->assertSeeText('Mémo personnel');
        $this->actingAs($this->admin())->get(route('knowledge.list', ['q' => 'Confidentiel']))->assertOk()->assertDontSeeText('Mémo personnel');
        $this->get(route('applications.index'))->assertDontSeeText('Mémo personnel');
        $this->get(route('knowledge.show', $article))->assertNotFound();
        $this->get(route('knowledge.read', $article))->assertNotFound();
        $this->get(route('knowledge.edit', $article))->assertNotFound();
        $this->put(route('knowledge.update', $article), [])->assertNotFound();
        $this->patch(route('knowledge.archive', $article))->assertNotFound();
    }

    public function test_readers_can_open_a_standalone_article_without_creating_or_tracking_a_share(): void
    {
        $article = Article::factory()->create(['shared' => true, 'body' => '## Connexion']);
        $url = route('knowledge.read', $article);

        $this->get($url)->assertRedirect(route('dashboard'));
        $this->actingAs(User::factory()->create())->get(route('knowledge.show', $article))
            ->assertSee('href="'.$url.'" target="_blank" rel="noopener noreferrer">Visualiser</a>', false);
        $this->get($url)->assertOk()->assertSeeText($article->title)->assertSee('<h2>Connexion</h2>', false)
            ->assertSeeText('Toute diffusion non autorisée est interdite.')->assertDontSeeText('Partage externe')
            ->assertDontSee('data-view-url')->assertDontSee('recordView');
        $this->assertDatabaseCount('article_shares', 0);
    }

    public function test_the_socrate_footer_appears_once_after_the_article_in_each_view(): void
    {
        $article = Article::factory()->create(['shared' => true, 'body' => 'Fin de la procédure']);
        $this->actingAs($this->admin());

        foreach (['knowledge.show', 'knowledge.edit', 'knowledge.read'] as $route) {
            $response = $this->get(route($route, $article))->assertOk()->assertSeeTextInOrder([
                'Fin de la procédure',
                'Cette documentation est la propriété du Groupe Socrate. Toute diffusion non autorisée est interdite.',
                'GROUPE SOCRATE', '91 AVENUE KLEBER, 75016 PARIS', 'SIRET 933 527 020 00012',
            ]);
            $this->assertSame(1, substr_count($response->getContent(), 'Toute diffusion non autorisée est interdite.'));
        }

        $this->get(route('knowledge.index'))->assertOk()->assertDontSeeText('Toute diffusion non autorisée est interdite.');
    }

    public function test_only_administrators_can_publish_and_readers_can_search_article_content(): void
    {
        $reader = User::factory()->create();
        $fields = ['title' => 'Procédures', 'body' => "## Connexion\n\n| Appareil | Réglage |\n| --- | --- |\n| Mac | Profil |", 'shared' => 1, 'position' => 0];
        $this->actingAs($reader)->post(route('knowledge.store'), $fields)->assertForbidden();
        $this->actingAs($this->admin())->post(route('knowledge.store'), $fields)->assertSessionHasNoErrors();
        $article = Article::firstOrFail();
        $this->get(route('knowledge.edit', $article))->assertOk()
            ->assertSeeInOrder([
                'id="article-actions"', 'class="btn btn-sm btn-outline-danger" type="submit" form="archive-form">Archiver',
                '>Annuler</a>', 'id="save-draft"',
            ], false)
            ->assertSee('aria-label="Édition en cours · La version publiée reste visible"', false)
            ->assertDontSee('aria-label="Article publié"', false);
        $this->actingAs($reader)->get(route('knowledge.show', $article))->assertOk()->assertSee('<table>', false)->assertSee('<h2>Connexion</h2>', false);
        $this->get(route('knowledge.list', ['q' => 'Profil']))->assertViewHas('results', fn ($results): bool => $results->contains($article));
        $this->get(route('knowledge.list', ['q' => 'Introuvable']))->assertSeeText('Aucun article trouvé.');
        $this->put(route('knowledge.update', $article), $fields)->assertForbidden();
        $this->patch(route('knowledge.archive', $article))->assertForbidden();
    }

    public function test_optional_menu_title_is_searchable_and_leaves_the_article_title_intact(): void
    {
        $title = 'Configuration de votre messagerie sur iPhone et Mac';
        $this->actingAs(User::factory()->create())->post(route('knowledge.store'), [
            'title' => $title, 'menu_title' => 'Mail & Apple',
        ])->assertSessionHasNoErrors();
        $article = Article::firstOrFail();
        $this->get(route('knowledge.show', $article))->assertOk()
            ->assertSee('>Mail &amp; Apple</a>', false)
            ->assertSee('title="'.$title.'"', false)
            ->assertSee('>'.$title.'</h1>', false);
        $this->get(route('knowledge.list', ['q' => 'Apple']))
            ->assertViewHas('results', fn ($results): bool => $results->contains($article));

        $url = route('knowledge.update', $article);
        $fields = ['title' => $title, 'version' => 1];
        $this->putJson($url, ['menu_title' => str_repeat('a', 61)] + $fields)->assertJsonValidationErrors('menu_title');
        $this->put($url, ['menu_title' => ''] + $fields)->assertSessionHasNoErrors();
        $this->assertNull($article->refresh()->menu_title);
        $this->get(route('knowledge.index'))->assertSeeText($title)->assertDontSeeText('Mail & Apple');
    }

    public function test_a_draft_menu_title_is_private_until_publication(): void
    {
        $author = $this->admin();
        $reader = User::factory()->create();
        $article = Article::factory()->create(['shared' => true, 'menu_title' => 'Ancien nom']);
        $url = route('knowledge.update', $article);
        $fields = ['title' => $article->title, 'version' => 1];
        $draft = $this->actingAs($author)->putJson($url, [
            'intent' => 'draft', 'menu_title' => 'Nouveau nom',
        ] + $fields)->assertOk()->json();
        $this->get(route('knowledge.edit', $article))->assertOk()
            ->assertSeeText('Nouveau nom')->assertSee('value="Nouveau nom"', false);
        $this->actingAs($reader)->get(route('knowledge.index'))
            ->assertSeeText('Ancien nom')->assertDontSee('Nouveau nom');
        $this->actingAs($author)->put($url, [
            'intent' => 'publish', 'draft_id' => $draft['id'], 'draft_version' => 1,
        ] + $fields)->assertSessionHasNoErrors();
        $this->actingAs($reader)->get(route('knowledge.index'))
            ->assertSeeText('Nouveau nom')->assertDontSeeText('Ancien nom');
    }

    public function test_nested_articles_cannot_create_cycles_or_move_to_another_space(): void
    {
        $user = User::factory()->create();
        $parent = Article::factory()->create(['title' => 'Informatique', 'user_id' => $user->id]);
        $other = Article::factory()->create();
        $shared = Article::factory()->create(['shared' => true]);
        $this->actingAs($user)->get(route('knowledge.create', ['parent' => $parent->id]))->assertOk();
        $fields = ['title' => 'Installation', 'parent_id' => $parent->id, 'position' => 1];
        $this->post(route('knowledge.store'), $fields)->assertSessionHasNoErrors();
        $child = Article::where('title', 'Installation')->firstOrFail();
        $this->get(route('knowledge.show', $child))->assertOk()->assertSeeInOrder(['Fil d’Ariane', 'Informatique', 'Installation']);
        foreach ([$child, $other, $shared] as $invalid) {
            $this->put(route('knowledge.update', $parent), ['version' => 1, 'parent_id' => $invalid->id] + $fields)->assertSessionHasErrors('parent_id');
        }
        $this->patch(route('knowledge.archive', $parent), ['version' => 1])->assertSessionHasErrors('parent_id');
        $this->patch(route('knowledge.archive', $child), ['version' => 1])->assertRedirect(route('knowledge.settings'));
        $this->get(route('knowledge.show', $child))->assertNotFound();
        $this->get(route('knowledge.settings'))->assertOk()->assertSeeText('Installation');
        $this->patch(route('knowledge.archive', $child), ['version' => 2])->assertRedirect();
        $this->assertFalse($child->refresh()->archived);
        $this->assertNull($child->parent_id);
    }

    public function test_edits_detect_stale_versions_and_check_links(): void
    {
        $user = User::factory()->create();
        $article = Article::factory()->create(['user_id' => $user->id]);
        $foreign = Application::factory()->create();
        $fields = ['title' => 'Nouvelle version', 'position' => 0, 'version' => 1];
        $this->actingAs($user)->put(route('knowledge.update', $article), $fields + ['applications' => [$foreign->id]])->assertSessionHasErrors('applications');
        $this->put(route('knowledge.update', $article), $fields)->assertRedirect(route('knowledge.show', $article));
        $this->put(route('knowledge.update', $article), ['title' => 'Conflit'] + $fields)->assertSessionHasErrors('version');
        $this->assertSame('Nouvelle version', $article->refresh()->title);
    }

    public function test_preview_escapes_unsafe_content(): void
    {
        $this->actingAs(User::factory()->create())->post(route('knowledge.preview'), ['body' => "**Texte**\n\n<script>alert(1)</script>\n\n[Test](javascript:alert(1))"])
            ->assertOk()->assertSee('<strong>Texte</strong>', false)->assertDontSee('<script>', false)->assertDontSee('javascript:', false);
    }

    public function test_editor_loads_its_local_styles_before_the_document_on_creation_and_editing(): void
    {
        $owner = User::factory()->create();
        $article = Article::factory()->create(['user_id' => $owner->id]);
        $this->actingAs($owner);

        foreach ([route('knowledge.create'), route('knowledge.edit', $article)] as $url) {
            $this->get($url)->assertOk()->assertSeeInOrder([
                'build/knowledge-editor.css', '</head>', 'id="editor-tools"', 'id="insert-menu"',
                '<a class="btn btn-sm btn-outline-secondary" href="', '>Annuler</a>', 'id="save-draft"', 'id="save"',
                'id="article-form" class="row"', 'class="col-xl-4 order-xl-last"', 'id="article-options"',
                'id="visual-editor" class="col-xl-8"', 'data-article-title', 'build/knowledge-editor.js',
            ], false)->assertDontSee('data-command="undo"', false)->assertDontSee('data-command="redo"', false)
                ->assertDontSee('id="preview-toggle"', false)->assertDontSee('id="preview"', false)
                ->assertDontSee('name="shared"', false);
        }

        $this->get(route('knowledge.show', $article))->assertOk()->assertDontSee('build/knowledge-editor.');
    }

    public function test_admin_can_choose_the_space_only_before_the_first_draft_is_saved(): void
    {
        $this->actingAs($this->admin())->get(route('knowledge.create'))->assertOk()
            ->assertSee('<select class="form-select" id="space" name="shared"', false);

        $fields = ['shared' => 1, 'title' => 'Guide'];
        $draft = $this->postJson(route('knowledge.store'), ['intent' => 'draft'] + $fields)->assertOk()->json();
        $this->get($draft['url'])->assertOk()
            ->assertSee('<input type="hidden" id="space" value="1" name="shared"', false);

        $this->post(route('knowledge.store'), $fields + [
            'intent' => 'publish', 'draft_id' => $draft['id'], 'draft_version' => $draft['version'],
        ])->assertSessionHasNoErrors();
        $this->get(route('knowledge.edit', Article::firstOrFail()))->assertOk()
            ->assertSee('<input type="hidden" id="space" value="1"', false)
            ->assertDontSee('name="shared"', false);
    }

    public function test_visual_editor_preserves_legacy_articles_and_saves_reordered_blocks(): void
    {
        $owner = User::factory()->create();
        $article = Article::factory()->create(['user_id' => $owner->id, 'body' => "## Ancien titre\n\n**Étape**"]);
        $this->actingAs($owner)->get(route('knowledge.edit', $article))->assertOk()
            ->assertSee('id="block-grip"', false)->assertSee('id="format-menu"', false)
            ->assertSee('<h2>Ancien titre</h2>', false)->assertSee('<strong>Étape</strong>', false);
        $html = '<p><u>Étape</u> <b>deux</b></p><h2>Ancien titre</h2><table><tbody><tr><td>Valeur</td></tr></tbody></table>';
        $this->put(route('knowledge.update', $article), ['version' => 1, 'position' => 0, 'title' => 'Procédure', 'body' => ArticleContent::BLOCKS.$html])
            ->assertRedirect(route('knowledge.show', $article));
        $this->get(route('knowledge.show', $article))->assertOk()->assertSee($html, false);
        $this->get(route('knowledge.edit', $article))->assertOk()->assertSee($html, false);
    }

    public function test_table_width_is_preserved_per_table_when_saving_and_reopening_an_article(): void
    {
        $rows = '<tbody><tr><td><p>Valeur</p></td></tr></tbody></table>';
        $body = ArticleContent::BLOCKS.'<table data-width="auto" style="min-width:50px">'.$rows
            .'<table data-width="200%" style="width:200%">'.$rows;
        $html = '<table data-width="auto">'.$rows.'<table>'.$rows;

        $this->actingAs(User::factory()->create())->post(route('knowledge.store'), [
            'title' => 'Tableaux', 'position' => 0, 'body' => $body,
        ])->assertSessionHasNoErrors();

        $article = Article::sole();
        $this->assertSame(ArticleContent::BLOCKS.$html, $article->body);
        $this->get(route('knowledge.show', $article))->assertOk()->assertSee($html, false);
        $this->get(route('knowledge.edit', $article))->assertOk()->assertSee($html, false)
            ->assertSeeTextInOrder(['Pleine largeur', 'Ajuster au contenu']);
    }

    public function test_long_articles_keep_all_paragraphs_through_preview_draft_and_publication(): void
    {
        $html = str_repeat('<p>Vérifiez les paramètres de votre messagerie professionnelle.</p>', 2000)
            .'<p>Dernière étape</p>';
        $fields = ['title' => 'Guide complet', 'shared' => 1, 'body' => ArticleContent::BLOCKS.$html];
        $this->actingAs($this->admin());
        $this->post(route('knowledge.preview'), ['body' => $fields['body']])->assertOk()->assertContent($html);

        $draft = $this->postJson(route('knowledge.store'), ['intent' => 'draft'] + $fields)->assertOk()->json();
        $this->get($draft['url'])->assertOk()->assertSee($html, false);
        $this->post(route('knowledge.store'), [
            'intent' => 'publish', 'draft_id' => $draft['id'], 'draft_version' => $draft['version'],
        ] + $fields)->assertSessionHasNoErrors();
        $article = Article::firstOrFail();
        $this->assertSame($fields['body'], $article->body);
        $this->get(route('knowledge.show', $article))->assertOk()->assertSee($html, false);
    }

    public function test_text_color_and_code_survive_preview_saving_and_reopening(): void
    {
        $html = '<p><span data-color="#a43bd2" style="--article-color:#a43bd2">Important</span> '
            .'<code>npm <span data-color="#1257ad" style="--article-color:#1257ad">ci</span></code></p>'
            .'<ul><li><pre><code><span data-color="#dc3545" style="--article-color:#dc3545">if</span>'
            ." (a &lt; b) {\n    run();\n}</code></pre></li></ul>"
            .'<ol><li><pre><code>npm ci</code></pre></li><li><pre><code>npm run build</code></pre></li></ol>';
        $body = ArticleContent::BLOCKS.$html;
        $this->actingAs(User::factory()->create());

        $this->post(route('knowledge.preview'), ['body' => $body])->assertOk()->assertSee($html, false);
        $this->post(route('knowledge.store'), ['title' => 'Exemple', 'body' => $body])->assertSessionHasNoErrors();
        $article = Article::firstOrFail();
        $this->get(route('knowledge.show', $article))->assertOk()->assertSee($html, false);
        $this->get(route('knowledge.edit', $article))->assertOk()->assertSee($html, false)
            ->assertSee('aria-label="Couleur du texte"', false)->assertSee('aria-label="Code en ligne"', false)
            ->assertSee('aria-label="Bloc de code"', false)->assertSee('data-command="insertCodeBlock"', false);
    }

    public function test_editor_accepts_only_hex_colors_and_discards_supplied_styles(): void
    {
        $body = ArticleContent::BLOCKS.'<p><span data-color="#abcdef" style="position:fixed">Un</span>'
            .'<span data-color="#123456;background:url(https://example.org)">Deux</span>'
            .'<span style="color:red" onclick="attack()">Trois</span></p>';

        $this->actingAs(User::factory()->create())->post(route('knowledge.preview'), ['body' => $body])
            ->assertOk()->assertSee('<span data-color="#abcdef" style="--article-color:#abcdef">Un</span>', false)
            ->assertSee('<span>Deux</span><span>Trois</span>', false)
            ->assertDontSee('position:fixed')->assertDontSee('background:url')->assertDontSee('attack()');
    }

    public function test_visual_editor_limits_markup_and_links_on_preview_and_save(): void
    {
        $body = ArticleContent::BLOCKS.'<p onclick="attack()"><script>attack()</script><a href="javascript:attack()">Test</a><a href="https://example.org">Aide</a><img src="x" onerror="attack()"></p>';
        $this->actingAs(User::factory()->create())->post(route('knowledge.preview'), ['body' => $body])
            ->assertOk()->assertSee('href="https://example.org" target="_blank" rel="noopener noreferrer"', false)
            ->assertDontSee('attack()')->assertSeeText('Test');
        $this->post(route('knowledge.store'), ['title' => 'Article', 'position' => 1, 'body' => $body])->assertSessionHasNoErrors();
        $article = Article::firstOrFail();
        $this->assertStringNotContainsString('attack()', $article->body);
        $this->get(route('knowledge.show', $article))->assertSeeText('Aide')->assertDontSee('attack()');
    }

    public function test_a_title_only_article_can_contain_subarticles_in_its_own_space(): void
    {
        $this->actingAs($this->admin())->post(route('knowledge.store'), ['title' => 'Informatique', 'shared' => 1, 'position' => 0])->assertSessionHasNoErrors();
        $parent = Article::firstOrFail();
        $url = route('knowledge.create', ['parent' => $parent->id]);
        $this->get(route('knowledge.show', $parent))->assertOk()->assertSee($url, false);
        $this->get($url)->assertOk()->assertSee('value="1" selected', false)
            ->assertSee('data-article-title', false)->assertSee('build/knowledge-editor.js')->assertDontSee('cdn.jsdelivr.net');
        $this->post(route('knowledge.store'), ['title' => 'Créer une signature', 'shared' => 1, 'position' => 1, 'parent_id' => $parent->id])->assertSessionHasNoErrors();
        $this->actingAs(User::factory()->create())->get(route('knowledge.show', $parent))
            ->assertSeeText('Sous-articles')->assertSeeText('Créer une signature')->assertDontSee($url, false);
    }

    public function test_only_local_images_can_be_embedded_and_access_follows_publication(): void
    {
        Storage::fake('local');
        $admin = $this->admin();
        $reader = User::factory()->create();
        $url = $this->actingAs($admin)->post(route('knowledge.images.store'), [
            'image' => UploadedFile::fake()->image('capture.png', 40, 25),
        ])->assertCreated()->json('url');
        $this->get($url)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->actingAs($reader)->get($url)->assertNotFound();
        $fields = ['title' => 'Procédure illustrée', 'position' => 1, 'body' => ArticleContent::BLOCKS
            .'<img src="'.$url.'"><img src="https://external.example.org/trace.png"><img src="data:image/png;base64,AAAA">'];
        $this->post(route('knowledge.store'), $fields)->assertSessionHasErrors('body');
        $this->assertDatabaseCount('articles', 0);
        $this->actingAs($admin)->post(route('knowledge.store'), $fields + ['shared' => 1])->assertSessionHasNoErrors();
        $article = Article::firstOrFail();
        $this->assertStringContainsString($url, $article->body);
        $this->assertStringNotContainsString('base64', $article->body);
        $this->actingAs($reader)->get(route('knowledge.show', $article))->assertSee($url, false)->assertDontSee('external.example.org');
        $this->get($url)->assertOk();
        $this->actingAs($admin)->patch(route('knowledge.archive', $article), ['version' => 1])->assertRedirect();
        $this->actingAs($reader)->get($url)->assertNotFound();
    }

    public function test_image_dimensions_survive_preview_draft_publication_and_reopening(): void
    {
        Storage::fake('local');
        $image = $this->actingAs($this->admin())->post(route('knowledge.images.store'), [
            'image' => UploadedFile::fake()->image('capture.png', 800, 600),
        ])->assertCreated()->json('url');
        $body = ArticleContent::BLOCKS.'<img src="'.$image.'" width="320" height="180" style="position:fixed">';
        $size = 'width="320" height="180" style="aspect-ratio:320 / 180"';
        $this->post(route('knowledge.preview'), ['body' => $body])->assertOk()
            ->assertSee($size, false)->assertDontSee('position:fixed');

        $fields = ['title' => 'Capture', 'shared' => 1, 'body' => $body];
        $draft = $this->postJson(route('knowledge.store'), ['intent' => 'draft'] + $fields)->assertOk()->json();
        $this->get($draft['url'])->assertOk()->assertSee($size, false);
        $this->post(route('knowledge.store'), [
            'intent' => 'publish', 'draft_id' => $draft['id'], 'draft_version' => $draft['version'],
        ] + $fields)->assertSessionHasNoErrors();
        $article = Article::firstOrFail();
        $this->get(route('knowledge.show', $article))->assertOk()->assertSee($size, false);
        $this->get(route('knowledge.edit', $article))->assertOk()->assertSee($size, false);
        $this->get($image)->assertOk();

        $this->put(route('knowledge.update', $article), [
            'version' => 1, 'title' => 'Capture', 'body' => ArticleContent::BLOCKS.'<img src="'.$image.'">',
        ])->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('width=', $article->refresh()->body);
        $this->assertStringContainsString($image, $article->body);
    }

    public function test_invalid_image_dimensions_and_inline_styles_are_discarded(): void
    {
        $url = route('knowledge.images.show', ['image' => fake()->uuid()], false);
        $html = '<img src="'.$url.'" width="0" height="30"><img src="'.$url.'" width="4097" height="60">'
            .'<img src="'.$url.'" width="100" height="25px" style="position:absolute">';
        $clean = ArticleContent::render(ArticleContent::BLOCKS.$html);
        $this->assertSame(str_repeat('<img src="'.$url.'" alt="" referrerpolicy="no-referrer">', 3), $clean);
    }

    public function test_removing_the_only_image_keeps_the_draft_empty_and_removes_it_on_publication(): void
    {
        Storage::fake('local');
        $image = $this->actingAs($this->admin())->post(route('knowledge.images.store'), [
            'image' => UploadedFile::fake()->image('capture.png', 40, 25),
        ])->assertCreated()->json('url');
        $title = 'Configuration de la messagerie';
        $this->post(route('knowledge.store'), [
            'title' => $title, 'shared' => 1, 'body' => ArticleContent::BLOCKS.'<img src="'.$image.'">',
        ])->assertSessionHasNoErrors();
        $article = Article::firstOrFail();
        $url = route('knowledge.update', $article);
        $fields = ['title' => $title, 'version' => 1, 'body' => ''];
        $draft = $this->putJson($url, ['intent' => 'draft'] + $fields)->assertOk()->json();

        $this->get($draft['url'])->assertOk()->assertDontSee($image, false);
        $this->get(route('knowledge.show', $article))->assertOk()->assertSee($image, false);
        $this->get($image)->assertOk();
        $this->put($url, [
            'intent' => 'publish', 'draft_id' => $draft['id'], 'draft_version' => $draft['version'],
        ] + $fields)->assertSessionHasNoErrors();
        $this->assertNull($article->refresh()->body);
        $this->get(route('knowledge.show', $article))->assertOk()->assertSeeText($title)->assertDontSee($image, false);
        $this->get(route('knowledge.edit', $article))->assertOk()->assertDontSee($image, false);
        $this->get($image)->assertNotFound();
    }

    public function test_private_images_are_not_available_to_another_user_and_svg_is_rejected(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->create())->post(route('knowledge.images.store'), [
            'image' => UploadedFile::fake()->createWithContent('fake.png', '<svg><script>alert(1)</script></svg>'),
        ])->assertSessionHasErrors('image');
        $url = $this->post(route('knowledge.images.store'), [
            'image' => UploadedFile::fake()->image('capture.jpg', 20, 20),
        ])->assertCreated()->json('url');
        $this->post(route('knowledge.store'), ['title' => 'Note', 'position' => 1, 'body' => ArticleContent::BLOCKS.'<img src="'.$url.'">'])->assertRedirect();
        $this->assertDatabaseCount('articles', 1);
        $this->get($url)->assertOk();
        $this->actingAs($this->admin())->get($url)->assertNotFound();
    }

    public function test_catalog_links_follow_the_current_url_and_check_the_readers_access(): void
    {
        $user = User::factory()->create();
        $app = Application::factory()->create(['user_id' => $user->id]);
        $link = route('applications.open', $app, false);
        $this->actingAs($user)->get(route('knowledge.create'))->assertSee($link, false)
            ->assertSeeText('Signature Gmail')->assertDontSeeText('Catalogue Xerox');
        $fields = ['title' => 'Lien', 'position' => 0, 'body' => ArticleContent::BLOCKS.'<a href="'.$link.'" target="_self">Ouvrir</a>'];
        $this->post(route('knowledge.store'), $fields)->assertSessionHasNoErrors();
        $this->get(route('knowledge.show', Article::sole()))
            ->assertSee('href="'.$link.'" target="_blank" rel="noopener noreferrer"', false);
        $this->get($link)->assertRedirect($app->url);
        $app->url = 'https://edition.example.org';
        $app->save();
        $this->get($link)->assertRedirect($app->url);
        $this->actingAs($this->admin())->get($link)->assertForbidden();
        $this->post(route('knowledge.store'), $fields + ['shared' => 1])->assertSessionHasErrors('applications');
        $this->get(route('knowledge.create'))->assertDontSee('<option value="'.$link.'"', false)->assertSeeText('Catalogue Xerox');
    }

    public function test_a_workspace_draft_is_visible_only_to_its_author_until_publication(): void
    {
        Storage::fake('local');
        $author = $this->admin();
        $other = $this->admin();
        $image = $this->actingAs($author)->post(route('knowledge.images.store'), [
            'image' => UploadedFile::fake()->image('brouillon.png', 24, 24),
        ])->assertCreated()->json('url');
        $fields = ['shared' => 1, 'title' => 'Note provisoire', 'body' => ArticleContent::BLOCKS.'<img src="'.$image.'">'];
        $draft = $this->postJson(route('knowledge.store'), ['intent' => 'draft'] + $fields)->assertOk()->json();
        $this->assertDatabaseCount('articles', 0);
        $this->get($draft['url'])->assertOk()->assertSeeText('Note provisoire')->assertSee($image, false);
        $this->get(route('knowledge.index'))->assertOk()->assertSeeText('Note provisoire')
            ->assertDontSee('aria-label="Article publié"', false);
        $resume = ['draft_id' => $draft['id'], 'draft_version' => 1];

        $this->actingAs($other)->get(route('knowledge.list'))->assertDontSee('Note provisoire');
        $this->get($draft['url'])->assertNotFound();
        $this->get($image)->assertNotFound();
        $this->postJson(route('knowledge.store'), $resume + $fields)->assertNotFound();
        $this->delete(route('knowledge.draft.discard', $draft['id']), ['version' => 1])->assertNotFound();
        $this->actingAs(User::factory()->create())->postJson(route('knowledge.store'), ['intent' => 'draft'] + $fields)->assertForbidden();

        $this->actingAs($author)->postJson(route('knowledge.store'), ['intent' => 'draft'] + $resume + $fields)
            ->assertOk()->assertJsonPath('version', 2);
        $this->post(route('knowledge.store'), $resume + $fields)->assertSessionHasErrors('draft_version');
        $this->post(route('knowledge.store'), ['intent' => 'publish', 'draft_version' => 2] + $resume + $fields)->assertRedirect();
        $this->assertDatabaseCount('article_drafts', 0);
        $this->actingAs($other)->get(route('knowledge.show', Article::firstOrFail()))->assertOk()->assertSeeText('Note provisoire')
            ->assertSee('aria-label="Article publié"', false);
        $this->get($image)->assertOk();
    }

    public function test_revision_keeps_the_published_article_and_links_unchanged_until_publication(): void
    {
        $author = $this->admin();
        $reader = User::factory()->create();
        $article = Article::factory()->create(['shared' => true, 'title' => 'En ligne', 'body' => 'Version initiale']);
        $fields = ['title' => 'Version future', 'body' => 'Texte confidentiel', 'version' => 1,
            'applications' => [Application::where('name', 'Gmail')->firstOrFail()->id]];
        $url = route('knowledge.update', $article);
        $draft = $this->actingAs($author)->putJson($url, ['intent' => 'draft'] + $fields)->assertOk()->json();
        $this->get(route('knowledge.show', $article))->assertOk()->assertSeeText('Version initiale')
            ->assertDontSeeText('Texte confidentiel')->assertSeeText('Reprendre le brouillon')
            ->assertSee('fa-check small text-success" role="img" title="Article publié · Vous avez un brouillon"', false)
            ->assertDontSee('Édition en cours');
        $this->get(route('knowledge.edit', $article))->assertOk()->assertSeeText('Texte confidentiel')
            ->assertSeeText('Enregistrer le brouillon')->assertSee('id="save"', false)
            ->assertSee('aria-label="Édition en cours · La version publiée reste visible"', false);
        $this->get(route('knowledge.index'))->assertOk()
            ->assertSee('aria-label="Article publié · Vous avez un brouillon"', false);
        $this->assertSame(1, $article->refresh()->version);
        $this->actingAs($reader)->get(route('knowledge.show', $article))->assertOk()->assertSeeText('Version initiale')->assertDontSee('Texte confidentiel')
            ->assertSee('aria-label="Article publié"', false)->assertDontSee('Vous avez un brouillon');
        $this->get(route('applications.index'))->assertDontSee('Version future')->assertDontSee('En ligne');
        $this->get(route('knowledge.list', ['q' => 'confidentiel']))->assertSeeText('Aucun article trouvé.');
        $this->actingAs($author)->put($url, ['intent' => 'publish', 'draft_id' => $draft['id'], 'draft_version' => 1] + $fields)->assertRedirect();
        $this->assertDatabaseCount('article_drafts', 0);
        $this->get(route('knowledge.show', $article))->assertOk()->assertSeeText('Modifier')->assertDontSeeText('Reprendre le brouillon');
        $this->get(route('knowledge.index'))->assertOk()->assertSee('aria-label="Article publié"', false);
        $this->actingAs($reader)->get(route('knowledge.show', $article))->assertSeeText('Texte confidentiel');
        $this->get(route('applications.index'))->assertSee('Version future');
    }

    public function test_publishing_a_revision_keeps_the_folder_selected_by_dragging_the_article(): void
    {
        [$article, $folder] = Article::factory()->count(2)->create(['shared' => true]);
        $url = route('knowledge.update', $article);
        $fields = ['version' => 1, 'title' => 'Nouveau titre', 'original_parent_id' => '', 'parent_id' => ''];
        $draft = $this->actingAs($this->admin())->putJson($url, ['intent' => 'draft'] + $fields)->assertOk()->json();
        $this->patchJson(route('knowledge.reorder', $article), ['placement' => 'inside', 'target_id' => $folder->id])->assertNoContent();
        $this->get(route('knowledge.edit', $article))->assertOk()->assertSee('value="'.$folder->id.'" selected', false);
        $this->put($url, ['intent' => 'publish', 'draft_id' => $draft['id'], 'draft_version' => 1] + $fields)->assertRedirect();
        $this->assertSame($folder->id, $article->refresh()->parent_id);
        $this->assertSame('Nouveau titre', $article->title);
    }

    public function test_a_stale_draft_cannot_overwrite_another_administrators_publication(): void
    {
        $author = $this->admin();
        $article = Article::factory()->create(['shared' => true]);
        $url = route('knowledge.update', $article);
        $draft = $this->actingAs($author)->putJson($url, [
            'intent' => 'draft', 'version' => 1, 'title' => 'Travail en cours',
        ])->assertOk()->json();
        $this->actingAs($this->admin())->get(route('knowledge.edit', $article))->assertDontSee('Travail en cours');
        $this->put($url, ['version' => 1, 'title' => 'Nouvelle publication', 'intent' => 'publish'])->assertRedirect();
        $this->actingAs($author)->get($draft['url'])->assertOk()->assertSeeText('Travail en cours')->assertSeeText('L’article publié a changé');
        $this->putJson($url, ['version' => 2, 'title' => 'Ancienne version', 'draft_id' => $draft['id'],
            'draft_version' => 1, 'intent' => 'publish'])->assertJsonValidationErrors('version');
        $this->assertSame('Nouvelle publication', $article->refresh()->title);
        $this->assertDatabaseHas('article_drafts', ['id' => $draft['id'], 'title' => 'Travail en cours']);
    }

    public function test_discarding_a_draft_does_not_remove_the_published_article(): void
    {
        $article = Article::factory()->create(['shared' => true, 'title' => 'Source']);
        $draft = $this->actingAs($this->admin())->putJson(route('knowledge.update', $article), [
            'version' => 1, 'title' => 'Révision', 'intent' => 'draft',
        ])->assertOk()->json();
        $this->delete(route('knowledge.draft.discard', $draft['id']), ['version' => 1])->assertRedirect();
        $this->assertDatabaseCount('article_drafts', 0);
        $this->assertSame('Source', $article->refresh()->title);
    }

    public function test_sorting_in_the_menu_keeps_children_and_survives_a_content_edit(): void
    {
        $owner = User::factory()->create();
        $first = Article::factory()->create(['user_id' => $owner->id, 'title' => 'Alpha']);
        $last = Article::factory()->create(['user_id' => $owner->id, 'title' => 'Zulu']);
        $child = Article::factory()->create(['user_id' => $owner->id, 'parent_id' => $last->id]);
        $this->actingAs($owner)->patchJson(route('knowledge.reorder', $last), ['target_id' => $first->id, 'placement' => 'before'])->assertNoContent();
        $this->put(route('knowledge.update', $first), ['title' => 'Alpha modifié', 'version' => 1, 'position' => 0])->assertRedirect();
        $this->get(route('knowledge.index'))->assertOk()->assertSeeTextInOrder(['Zulu', 'Alpha modifié']);
        $this->assertSame($last->id, $child->refresh()->parent_id);
        $this->assertSame(1, $first->refresh()->position);
    }

    public function test_a_branch_can_change_levels_without_cycles_or_crossing_spaces(): void
    {
        $owner = User::factory()->create();
        [$folder, $destination] = Article::factory()->count(2)->create(['user_id' => $owner->id]);
        $child = Article::factory()->create(['user_id' => $owner->id, 'parent_id' => $folder->id]);
        $other = Article::factory()->create();
        $shared = Article::factory()->create(['shared' => true]);
        $url = route('knowledge.reorder', $folder);
        $inside = ['placement' => 'inside', 'target_id' => $destination->id];
        $this->actingAs($owner)->patchJson($url, $inside)->assertNoContent();
        $this->assertSame($destination->id, $folder->refresh()->parent_id);
        $this->assertSame($folder->id, $child->refresh()->parent_id);
        $this->patchJson($url, ['placement' => 'inside', 'target_id' => $child->id])->assertJsonValidationErrors('parent_id');
        $this->patchJson($url, ['placement' => 'before', 'target_id' => $shared->id])->assertJsonValidationErrors('target_id');
        $this->patchJson($url, ['placement' => 'inside', 'target_id' => $other->id])->assertNotFound();
        $this->patchJson(route('knowledge.reorder', $other), $inside)->assertNotFound();
        $this->assertSame($destination->id, $folder->refresh()->parent_id);
        $this->patchJson($url, ['placement' => 'root'])->assertNoContent();
        $this->assertNull($folder->refresh()->parent_id);
    }

    public function test_only_an_administrator_can_move_a_shared_folder(): void
    {
        [$folder, $other] = Article::factory()->count(2)->create(['shared' => true]);
        $child = Article::factory()->create(['shared' => true, 'parent_id' => $folder->id]);
        $url = route('knowledge.reorder', $folder);
        $payload = ['target_id' => $other->id, 'placement' => 'inside'];
        $this->actingAs(User::factory()->create())->patchJson($url, $payload)->assertForbidden();
        $this->actingAs($this->admin())->patchJson($url, $payload)->assertNoContent();
        $this->assertSame($other->id, $folder->refresh()->parent_id);
        $this->assertSame($folder->id, $child->refresh()->parent_id);
        $this->patchJson($url, ['target_id' => $other->id, 'placement' => 'after'])->assertNoContent();
        $this->assertNull($folder->refresh()->parent_id);
        $this->assertSame(1, $folder->position);
    }

    public function test_a_restricted_branch_is_hidden_in_search_guides_images_and_direct_links(): void
    {
        Storage::fake('local');
        $admin = $this->admin();
        [$reader, $outsider] = User::factory()->count(2)->create();
        $group = Group::factory()->create(['knowledge_only' => true, 'name' => 'Support & réseau']);
        $second = Group::factory()->create(['knowledge_only' => true, 'name' => 'Direction']);
        $second->users()->attach($reader);
        $this->actingAs($admin)->get(route('knowledge.create', ['shared' => 1]))->assertSeeText('Tous')->assertSeeText($group->name);
        $this->post(route('knowledge.store'), [
            'title' => 'Dossier réservé', 'shared' => 1, 'audience' => 'groups', 'groups' => [$group->id, $second->id],
        ])->assertSessionHasNoErrors();
        $parent = Article::firstOrFail();
        $image = $this->post(route('knowledge.images.store'), [
            'image' => UploadedFile::fake()->image('photo.png', 20, 20),
        ])->assertCreated()->json('url');
        $this->post(route('knowledge.store'), [
            'title' => 'Procédure réservée', 'shared' => 1, 'parent_id' => $parent->id,
            'audience' => 'all', 'applications' => [Application::where('name', 'Gmail')->firstOrFail()->id],
            'body' => ArticleContent::BLOCKS.'<img src="'.$image.'">',
        ])->assertSessionHasNoErrors();
        $child = Article::where('parent_id', $parent->id)->firstOrFail();
        $this->get(route('knowledge.show', $child))->assertOk();
        $this->actingAs($reader)->get(route('knowledge.show', $child))->assertOk()->assertSeeText('Dossier réservé')
            ->assertSee('title="Groupes : Direction, Support &amp; réseau"', false)
            ->assertSee('title="Hérité de Dossier réservé · Groupes : Direction, Support &amp; réseau"', false)
            ->assertDontSee('Lecture réservée à certains groupes');
        $this->get(route('applications.index'))->assertSeeText('Procédure réservée');
        $this->get($image)->assertOk();
        $this->actingAs($outsider)->get(route('knowledge.index'))->assertDontSee('Dossier réservé')->assertDontSee('Procédure réservée')
            ->assertDontSee($group->name)->assertDontSee($second->name);
        $this->get(route('knowledge.list', ['q' => 'Procédure']))->assertSeeText('Aucun article trouvé.');
        $this->get(route('knowledge.show', $parent))->assertNotFound();
        $this->get(route('knowledge.show', $child))->assertNotFound();
        $this->get(route('applications.index'))->assertDontSee('Procédure réservée');
        $this->get($image)->assertNotFound();
        $this->actingAs($admin)->patchJson(route('knowledge.reorder', $child), ['placement' => 'root'])->assertNoContent();
        $this->actingAs($outsider)->get(route('knowledge.show', $child))->assertOk();
    }

    public function test_publishing_an_independent_branch_exposes_only_that_branch_until_inheritance_is_restored(): void
    {
        $admin = $this->admin();
        $reader = User::factory()->create();
        $group = Group::factory()->create(['knowledge_only' => true, 'name' => 'Équipe technique']);
        $parent = Article::factory()->create(['shared' => true, 'title' => 'Dossier confidentiel']);
        $parent->groups()->attach($group);
        $child = Article::factory()->create(['shared' => true, 'parent_id' => $parent->id, 'title' => 'Incidents']);
        $sibling = Article::factory()->create(['shared' => true, 'parent_id' => $parent->id, 'title' => 'Notes internes']);
        $leaf = Article::factory()->create(['shared' => true, 'parent_id' => $child->id]);
        $url = route('knowledge.update', $child);
        $fields = ['title' => 'Incidents', 'parent_id' => $parent->id, 'version' => 1, 'audience' => 'all'];

        $this->actingAs($reader)->putJson($url, ['ignore_parent_groups' => 1] + $fields)->assertForbidden();
        $draft = $this->actingAs($admin)->putJson($url, ['intent' => 'draft', 'ignore_parent_groups' => 1] + $fields)->assertOk()->json();
        $this->get($draft['url'])->assertOk()->assertSee('name="ignore_parent_groups" value="1" checked', false);
        $this->actingAs($reader)->get(route('knowledge.show', $child))->assertNotFound();

        $this->actingAs($admin)->put($url, ['intent' => 'publish', 'draft_id' => $draft['id'], 'draft_version' => 1] + $fields)->assertRedirect();
        $this->get(route('knowledge.show', $child))->assertOk()->assertSee('Accessible à tous les collaborateurs');
        $this->actingAs($reader)->get(route('knowledge.show', $leaf))->assertOk()
            ->assertSee('data-node="'.$child->id.'"', false)->assertSeeText('Incidents')
            ->assertDontSee('Dossier confidentiel')->assertDontSee('Notes internes')->assertDontSee('Équipe technique');
        $this->get(route('knowledge.show', $parent))->assertNotFound();
        $this->get(route('knowledge.show', $sibling))->assertNotFound();

        $this->actingAs($admin)->put($url, ['title' => 'Incidents', 'ignore_parent_groups' => 0, 'version' => 2])->assertRedirect();
        $this->assertSame($parent->id, $child->refresh()->parent_id);
        $this->actingAs($reader)->get(route('knowledge.show', $child))->assertNotFound();
        $this->get(route('knowledge.show', $leaf))->assertNotFound();
    }

    public function test_an_independent_group_replaces_ancestor_restrictions_and_is_inherited_by_descendants(): void
    {
        $parentGroup = Group::factory()->create(['knowledge_only' => true, 'name' => 'Direction']);
        $childGroup = Group::factory()->create(['knowledge_only' => true, 'name' => 'Support']);
        [$manager, $technician] = User::factory()->count(2)->create();
        $parentGroup->users()->attach($manager);
        $childGroup->users()->attach($technician);
        $parent = Article::factory()->create(['shared' => true, 'title' => 'Dossier réservé']);
        $parent->groups()->attach($parentGroup);
        $folder = Article::factory()->create(['shared' => true, 'parent_id' => $parent->id]);

        $this->actingAs($this->admin())->post(route('knowledge.store'), [
            'title' => 'Incidents', 'shared' => 1, 'parent_id' => $folder->id, 'ignore_parent_groups' => 1,
            'audience' => 'groups', 'groups' => [$childGroup->id],
        ])->assertSessionHasNoErrors();
        $child = Article::where('parent_id', $folder->id)->firstOrFail();
        $leaf = Article::factory()->create(['shared' => true, 'parent_id' => $child->id]);

        $this->actingAs($manager)->get(route('knowledge.show', $child))->assertNotFound();
        $this->actingAs($technician)->get(route('knowledge.show', $leaf))->assertOk()
            ->assertSee('title="Groupes : Support"', false)
            ->assertSee('title="Hérité de Incidents · Groupes : Support"', false)
            ->assertDontSee('Dossier réservé')->assertDontSee('Groupes : Direction');
        $this->get(route('knowledge.show', $folder))->assertNotFound();
    }

    public function test_moving_a_branch_to_the_root_resets_its_exception_before_moving_it_back(): void
    {
        $group = Group::factory()->create(['knowledge_only' => true]);
        $parent = Article::factory()->create(['shared' => true]);
        $parent->groups()->attach($group);
        $article = Article::factory()->create(['shared' => true, 'parent_id' => $parent->id, 'ignore_parent_groups' => true]);
        $url = route('knowledge.reorder', $article);
        $this->actingAs($this->admin())->putJson(route('knowledge.update', $article), [
            'intent' => 'draft', 'version' => 1, 'title' => 'Révision',
        ])->assertOk();

        $this->patchJson($url, ['placement' => 'root'])->assertNoContent();
        $this->assertFalse($article->refresh()->ignore_parent_groups);
        $this->assertDatabaseHas('article_drafts', ['article_id' => $article->id, 'parent_id' => null, 'ignore_parent_groups' => false]);
        $this->patchJson($url, ['placement' => 'inside', 'target_id' => $parent->id])->assertNoContent();
        $this->actingAs(User::factory()->create())->get(route('knowledge.show', $article))->assertNotFound();
    }

    public function test_draft_readers_are_applied_only_on_publication_and_preserved_on_later_edits(): void
    {
        $member = User::factory()->create();
        $other = User::factory()->create();
        $group = Group::factory()->create(['knowledge_only' => true]);
        $group->users()->attach($member);
        $article = Article::factory()->create(['shared' => true]);
        $url = route('knowledge.update', $article);
        $fields = ['version' => 1, 'title' => 'Compte rendu'];
        $admin = $this->admin();
        $draft = $this->actingAs($admin)->putJson($url, ['intent' => 'draft', 'audience' => 'groups', 'groups' => [$group->id]] + $fields)->assertOk()->json();
        $this->delete(route('groups.destroy', $group))->assertSessionHasErrors('group');
        $this->get($draft['url'])->assertOk()->assertSee('value="groups" checked', false);
        $this->actingAs($other)->get(route('knowledge.show', $article))->assertOk();
        $this->actingAs($admin)->put($url, ['intent' => 'publish', 'draft_id' => $draft['id'], 'draft_version' => 1] + $fields)->assertRedirect();
        $this->put($url, ['version' => 2, 'title' => 'Compte rendu corrigé'])->assertRedirect();
        $this->actingAs($other)->get(route('knowledge.show', $article))->assertNotFound();
        $this->actingAs($member)->get(route('knowledge.show', $article))->assertOk();
        $this->actingAs($admin)->put($url, ['version' => 3, 'title' => 'Compte rendu public', 'audience' => 'all'])->assertRedirect();
        $this->actingAs($other)->get(route('knowledge.show', $article))->assertOk();
    }

    public function test_restricted_publication_requires_a_valid_knowledge_group_and_cannot_share_a_private_note(): void
    {
        $url = route('knowledge.store');
        $fields = ['title' => 'Interne', 'shared' => 1, 'audience' => 'groups'];
        $this->actingAs($this->admin())->post($url, $fields)->assertSessionHasErrors('groups');
        $this->post($url, ['groups' => [Group::factory()->create()->id]] + $fields)->assertSessionHasErrors('groups.0');
        $group = Group::factory()->create(['knowledge_only' => true]);
        $this->post($url, ['groups' => [$group->id], 'shared' => 0] + $fields)->assertSessionHasErrors('groups');
        $this->post($url, ['title' => 'Note privée', 'ignore_parent_groups' => 1])->assertSessionHasErrors('ignore_parent_groups');
        $this->assertDatabaseCount('articles', 0);
    }
}

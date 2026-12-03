<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controllers\Controller;
use App\Controllers\Realtime\TicketManager;
use App\Models\Activity;
use App\Models\NotificationReceiver;
use App\Models\Notification;
use App\Models\Permission;
use App\Models\RoleUser;
use App\Models\User;
use App\Seeders\ActivityLogSeeder;
use App\Seeders\PermissionSeeder;
use App\Seeders\RoleSeeder;
use Core\Database\Grammar\MySqlGrammar;
// use Core\Database\Schema\Migrator;
use Core\Database\Schema\MySqlSchemaBuilder;
use Core\Debug\Debug;
use Core\Events\EventDispatcher;
use Core\Filesystem\File;
use Core\Filesystem\FileWriterInterface;
use Core\Realtime\Models\RealtimeQueue;
use Core\Security\Authorization\Gate;
use Core\Security\Hasher;
use Core\Support\Data\Data;
use Core\Support\Str;
use Core\View\ViewFactory;
use Core\Support\Date as SupportDate;
use Core\Realtime\{DatabaseEventLog, LogBroadcaster};
use Core\Http\{JsonResponse, Request, Response, SessionInterface};
use Core\Security\RealtimeTicket;
use Core\View\Component\NavItem;
use Core\View\Page\PageFactory;
use Core\View\Page\Type\ArticlePageType;
use Core\View\Page\Type\ErrorPageType;
use Core\View\Page\Type\LandingPageType;
use Core\View\Page\Type\StaticPageType;

/**
 * Active/désactive la 2FA TOTP pour un utilisateur déjà authentifié
 * (paramètres du compte — nécessite d'être connecté).
 */
final class TestController extends Controller
{
    public function __construct(
        protected readonly ViewFactory $factory,
    ) {
    }
    public function view(Request $request)
    {
        // $this->_migration('rollback');
        return $this->pages($request);
    }
    public function pdf()
    {

        $doc = new \Core\Support\PDF\Document();
        $page = $doc->addPage();
        $page->setFont(\Core\Support\PDF\Font\StandardFont::helvetica(), 20)->text('Bonjour', 50, 80);
        $doc->write('Texte long, retour à la ligne et pagination automatiques…');
        app()->files()->setPath('pdf_output', 'storage/pdf');
        $output = app()->files()->getDirectoryPath('pdf_output');
        (new \Core\Support\PDF\Output\FileOutput($output))->write('rapport.pdf', $doc->render());
        exit;
    }
    public function pages(Request $request)
    {
        // $this->_migration();

        $this->csrfManager = new \Core\Security\CsrfTokenManager(app()->session(), self::TOKEN_NAME);
        /**
         * @var User $user */
        $user = app()->user();
        // \Core\Debug\Debug::dump($user);

        // $page = $demoData->page('dashboard',);
        $data = [
            'csrf_token' => $this->csrfManager->generateToken(),
            'user' => $user->toArray(),
            'navelements' => \App\Helpers\NavbarFactory::navbar($user),
            'activeNavTab' => 'profile',
            'profile_image' => "/dashboard/assets/profile-image/" . ($user['profile_image'] ?? "default.png"),
        ];

        return $this->factory->render('public.test.example-page', $data);
    }


    private function wordlist(int $words = 1500)
    {

        $keywords = [
            'wifi',
            'wi',
            'fi',
            'tel',
            '06',
            '07',
            '212',
            'gmail',
            'dar',
            'dr',
            'dir',
            '7an',
            'Sal',
            'Sar',
            'Sam',
        ];

        $keywords = array_values(array_unique($keywords));

        $years = range(1960, 2026);

        $numbers = range(0, 999);

        $specials = [
            '!',
            '@',
            '#',
            '$',
            '%',
            '&',
            '*',
            '.',
            '_',
            '-',
            '+',
        ];

        $keys = [];

        /**
         * Ajoute une clé si elle n'existe pas déjà.
         */
        $add = function (string $key) use (&$keys): void {
            if (strlen($key) >= 8) {
                $keys[$key] = true;
            }
        };

        /*
            |--------------------------------------------------------------------------
            | 1. Mot simple
            |--------------------------------------------------------------------------
            */

        foreach ($keywords as $keyword) {
            $add($keyword);
        }

        /*
            |--------------------------------------------------------------------------
            | 2. Variations de casse
            |--------------------------------------------------------------------------
            */

        foreach ($keywords as $keyword) {
            $add(strtolower($keyword));
            $add(strtoupper($keyword));
            $add(ucfirst(strtolower($keyword)));
        }

        /*
            |--------------------------------------------------------------------------
            | 3. Mot + année
            |--------------------------------------------------------------------------
            */

        foreach ($keywords as $keyword) {
            foreach ($years as $year) {
                $add($keyword . $year);
                $add($keyword . '_' . $year);
                $add($keyword . '-' . $year);
                $add($keyword . '@' . $year);
                $add($keyword . '#' . $year);
            }
        }

        /*
            |--------------------------------------------------------------------------
            | 4. Année + mot
            |--------------------------------------------------------------------------
            */

        foreach ($keywords as $keyword) {
            foreach ($years as $year) {
                $add($year . $keyword);
                $add($year . '_' . $keyword);
                $add($year . '@' . $keyword);
            }
        }

        /*
            |--------------------------------------------------------------------------
            | 5. Mot + chiffres courts
            |--------------------------------------------------------------------------
            */

        foreach ($keywords as $keyword) {
            foreach (range(0, 99) as $number) {

                $number = str_pad(
                    (string) $number,
                    2,
                    '0',
                    STR_PAD_LEFT
                );

                $add($keyword . $number);
                $add($keyword . $number . '!');
                $add($keyword . $number . '@');
                $add($keyword . $number . '#');
            }
        }

        /*
            |--------------------------------------------------------------------------
            | 6. Mot + chiffres classiques
            |--------------------------------------------------------------------------
            */

        foreach ($keywords as $keyword) {
            foreach ([123, 1234, 12345, 111, 1111, 0000, 2020, 2021, 2022, 2023, 2024, 2025, 2026] as $number) {
                $add($keyword . $number);
                $add($keyword . $number . '!');
                $add($keyword . $number . '@');
                $add($keyword . '@' . $number);
            }
        }

        /*
            |--------------------------------------------------------------------------
            | 7. Caractères spéciaux
            |--------------------------------------------------------------------------
            */

        foreach ($keywords as $keyword) {
            foreach ($specials as $special) {
                $add($keyword . $special . '123');
                $add($keyword . $special . '1234');
                $add($keyword . $special . '2024');
                $add($keyword . $special . '2025');
                $add($keyword . $special . '2026');
            }
        }

        /*
            |--------------------------------------------------------------------------
            | 8. Combinaisons de deux mots
            |--------------------------------------------------------------------------
            */

        foreach ($keywords as $first) {
            foreach ($keywords as $second) {

                if ($first === $second) {
                    continue;
                }

                $add($first . $second);
                $add($first . $second . '123');
                $add($first . $second . '!');
                $add($first . '@' . $second);
                $add($first . '_' . $second);
                $add($first . '-' . $second);
            }
        }

        /*
            |--------------------------------------------------------------------------
            | 9. Variations "password classiques"
            |--------------------------------------------------------------------------
            */

        foreach ($keywords as $keyword) {

            $variants = [
                $keyword . '123456',
                $keyword . '123456789',
                $keyword . '123',
                $keyword . '1234',
                $keyword . '12345',
                $keyword . '0000',
                $keyword . '1111',
                $keyword . '111111',
                $keyword . '000000',
                $keyword . '!',
                $keyword . '!!',
                $keyword . '@',
                $keyword . '@@',
                $keyword . '#',
                $keyword . '$',
                $keyword . '01',
                $keyword . '007',
            ];

            foreach ($variants as $variant) {
                $add($variant);
            }
        }

        /*
            |--------------------------------------------------------------------------
            | 10. Limiter à 1400 entrées
            |--------------------------------------------------------------------------
            */

        $keys = array_keys($keys);

        shuffle($keys);

        $keys = array_slice($keys, 0, $words);

        /*
            |--------------------------------------------------------------------------
            | Résultat
            |--------------------------------------------------------------------------
            */

        echo "Nombre de clés : " . count($keys) . PHP_EOL;

        /**
         * @var FileWriterInterface $writer
         */
        $writer = app()->get(FileWriterInterface::class);
        $lines = 0;
        $writer->write('config', 'passwords.txt', '');
        foreach ($keys as $key) {
            if ($writer->appendLine('config', 'passwords.txt', (string) $key))
                $lines++;
        }
    }
    public function main()
    {

        // $pages = new PageFactory($this->factory);

        // $pages->register(new ArticlePageType())
        //     ->register(new LandingPageType())
        //     ->register(new ErrorPageType())
        //     ->register(new StaticPageType());
        // $page = $pages->error(404, 'Cette page n\'existe pas.');
        // http_response_code($page->status());   // 404
        // echo $page->render();

        // // Type créé à la volée, sans classe
        // $pages->define('cgu', 'pages.static', defaults: [
        //     'heading' => 'Conditions générales',
        //     'content' => '<p>Texte des CGU…</p>',
        // ]);

        // echo $pages->render('article', [
        //     'headline' => 'Lancement du projet',
        //     'author'   => 'Noor',
        //     'date'     => '26 octobre 2026',
        //     'tags'     => ['php', 'vues'],
        //     'body'     => '<p>Premier paragraphe…</p>',
        //     'description' => 'Annonce du lancement.',
        // ]);
        // $page = $pages->make('landing', [
        //     'headline' => 'Votre produit, en mieux',
        //     'subtitle' => 'Simple, rapide, fiable.',
        //     'cta'      => ['label' => 'Essayer', 'url' => '/signup'],
        //     'features' => [
        //         ['title' => 'Rapide',   'text' => 'Chargement instantané.'],
        //         ['title' => 'Sécurisé', 'text' => 'Échappement automatique.'],
        //     ],
        // ])
        //     ->canonical('https://exemple.com/')
        //     ->script('js', '/landing.js');

        // echo $page->render();

        // $ticket = new TicketManager();
        // $tickets = \Core\Realtime\Models\RealtimeOrganization::hasActive();
        // /**
        //  * @var User $user
        //  */
        // $user = app()->user();

        // $this->_seeder();
        // $broadcaster = app()->get('logCaster');
        // $broadcaster->publish('public.news', json_encode(
        //     ['title' => 'Commande expédiée'],
        //     JSON_THROW_ON_ERROR,
        // ));
        // exit;
        // $this->_seeder();
        // $broadcaster = app()->get('logCaster');
        // $broadcaster->publish('msg_no_read.1', json_encode(
        //     ['type' => 'notification', 'title' => 'Commande expédiée'],
        //     JSON_THROW_ON_ERROR,
        // ));
        // $chemin = '/var/www/framework/src/App/Migrations/AddMigrationHere.php';
        // $this->_seeder();
        // $data = Data::create([
        //     'chemin' => $chemin,
        //     'ROOT' => ROOT_DIR,
        //     'cut' => Str::replaceFirst(ROOT_DIR, '/', $chemin),
        // ]);
        // $rules = [
        //     'chemin' => 'required|numeric|no_sql|no_html',
        //     'ROOT' => 'required|no_sql|no_html',
        //     'cut' => 'required|username|no_sql|no_html',
        // ];
        // $this->permissions();
        // $ahmed = User::find(1);
        // $permission = Permission::findByName('users.view');
        // $has = $permission->grantToUser($ahmed);
        // Debug::dd([
        //     "ahmed" => $ahmed->getName(),
        //     "role" => $ahmed->roleSlugs(),
        //     "permission" => $permission,
        //     "has" => $has,
        //     "effective" => $ahmed->effectivePermissions(),
        // ]);

        // $granted = $permission->grantToUser($superAdmin);
        // if ($ahmed->canGrantToUser($superAdmin, $permission)) {
        //     $permission->grantToUser($superAdmin->getKey());
        //     $superAdmin->forgetAuthorizationCache();
        // }
        // $can = $ahmed->canExerciseOn($superAdmin, $permission->getName());

        // $this->createUser();
        // Debug::dd(SupportDate::humanizeDuration((time() - (time() - 300))));
        // Debug::pd($data->validate($rules));

        // echo Str::replaceFirst('name', 'Noureddine', 'Testing if it can change name', );
        // $connection = app()->get('connection')->connection();
        // Notification::setConnection($connection, new MySqlGrammar());

        // $account = User::find(10);
        // $permissions = Permission::list(["id", "name", "description"]);
        // $permissions = Permission::groupByName($permissions);
        // $effectivesPermissions = $account->effectivePermissions();
        // $effectivesPermissions = Permission::groupByName($effectivesPermissions);
        // $nonEffectives = [];
        // foreach ($permissions as $resource => $actions) {
        //     $effectiveActions = $effectives[$resource] ?? [];

        //     $nonEffectives[$resource] = array_values(
        //         array_diff($actions, $effectiveActions)
        //     );
        // }
        // Debug::dd([
        //     "permissions" => $permissions,
        //     // "effectives" => $effectivesPermissions,
        //     // "nonEffectives" => $nonEffectives,
        // ]);
        // $this->data['permissions'] = $permissions;
        return $this->factory->render('test.test', $this->data);
    }
    public function testActivities($connection)
    {
        $connection = app()->get('connection')->connection();
        Activity::setConnection($connection, new MySqlGrammar());
        $activities = Activity::all();
        $activities = array_map(function ($activitie) {
            return [
                'id' => $activitie->id,
                'action' => $activitie->action,
                'created_at' => $activitie->created_at ?? date(''),
                'ip' => $activitie->ip_address,
                'agent' => Str::limit($activitie->user_agent, 30),
            ];
        }, $activities);
        return $activities;
    }
    private function _seeder()
    {
        $connection = app()->get('connection')->connection();
        $grammar = new MySqlGrammar();
        $seeder = $auto = new \Core\Database\Seeder\Auto\AutoSeeder(
            $connection,
            $grammar,
            new \Core\Database\Seeder\Faker\Faker('ar_MA')
        );
        // $report = $auto->seedMany(['users' => 4, 'role_user' => 4]);
        Debug::dd(User::search('name', 'اء')->toArray());
        // Debug::dd($report->inserted());
        // $seeders = [
        //     // '\App\Seeders\RealtimeChannelRuleSeeder',
        //     // '\App\Seeders\PermissionSeeder',
        //     '\App\Seeders\RolePermissionSeeder'

        // ];
        // foreach ($seeders as $seeder) {

        //     $seeder = new $seeder($connection, $grammar);
        //     $seeder->run();
        // }
        // Debug::dd("terminé!");
    }
    private function permissions()
    {
        $added = 0;
        foreach (PermissionSeeder::permissions() as $key => $value) {
            $added += Permission::table()->upsert([
                "name" => $key,
                "description" => $value,
            ], ['name']);
        }
        Debug::dd($added);
    }
    private function _migration(string $type = 'run')
    {
        $connection = app()->get('connection')->connection();
        $migrator = new \Core\Database\Schema\Migrator($connection, new MySqlSchemaBuilder($connection));
        // $migrator->alterTable(
        //     'groups',
        //     add: function (\Core\Database\Schema\Blueprint $table) {
        //         $table->boolean('is_system')->default(false);
        //     }
        // );
        // exit;

        $migrations = [
            'inventory_catalog' => new \App\Migrations\CreateInventoryCatalogTables(),
        ];
        $migrated = match ($type) {
            'run' => $migrator->runOnly($migrations),
            'rollback' => $migrator->rollbackOnly($migrations),
        };

        Debug::dd($migrated !== []
            ? "Migration $type terminée : " . implode(', ', $migrated)
            : "Migration $type : rien à faire.");
    }
}

final class DemoData
{
    public static function load(string $name): array
    {

        $files = app()->files();
        if (!$files->hasPath('locales')) {
            $files->setPath(
                'locales',
                'storage/files/locales'
            );
        }
        return json_decode($files->read('locales', "{$name}.json"), true) ?? [];
    }

    public static function nav(): array
    {
        return [
            NavItem::link('Tableau de bord', '/dashboard', 'dashboard'),
            NavItem::link('Utilisateurs', '/users', 'users'),
            NavItem::link('Contenus', '/content', 'content'),
            NavItem::link('Formulaires', '/forms', 'forms'),
            NavItem::link('Profil', '/profile', 'profile'),
            NavItem::link('Paramètres', '/settings', 'settings'),
            NavItem::link('Catalogue', '/catalogue', 'catalogue'),
        ];
    }

    public static function currentUser(): array
    {
        return self::load('users')[0] ?? ['name' => 'Démo'];
    }

    /** Données communes à toutes les pages applicatives. */
    private static function base(string $activeKey, array $breadcrumbs = []): array
    {
        return ['nav' => self::nav(), 'activeKey' => $activeKey, 'user' => self::currentUser(), 'breadcrumbs' => $breadcrumbs];
    }

    /** @return array{view:string,data:array} — à passer à votre moteur de rendu */
    public static function page(string $page, ?int $id = null): array
    {
        $json = JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE;
        switch ($page) {
            case 'dashboard':
                $d = self::load('dashboard');
                return [
                    'view' => 'views.dashboard.index',
                    'data' => self::base('dashboard') + [
                        'periods' => $d,
                        'demoJson' => json_encode(['activities' => self::load('activities')], $json),
                    ]
                ];
            case 'users':
                return [
                    'view' => 'views.users.index',
                    'data' => self::base('users', [['label' => 'Utilisateurs', 'url' => '/users']]) + [
                        'demoJson' => json_encode(['users' => self::load('users')], $json),
                    ]
                ];
            case 'profile':
                return [
                    'view' => 'views.profile.index',
                    'data' => self::base('profile', [['label' => 'Profil', 'url' => '/profile']]) + [
                        'profile' => self::currentUser(),
                        'activities' => array_slice(self::load('activities'), 0, 6),
                    ]
                ];
            case 'settings':
                return [
                    'view' => 'views.settings.index',
                    'data' => self::base('settings', [['label' => 'Paramètres', 'url' => '/settings']]) + [
                        'demoJson' => json_encode(['sessions' => self::load('sessions')], $json),
                    ]
                ];
            case 'content':
                return [
                    'view' => 'views.content.index',
                    'data' => self::base('content', [['label' => 'Contenus', 'url' => '/content']]) + [
                        'demoJson' => json_encode(['resources' => self::load('resources')], $json),
                    ]
                ];
            case 'content.show':
                $found = null;
                foreach (self::load('resources') as $r) {
                    if ($r['id'] === $id) {
                        $found = $r;
                    }
                }
                return ['view' => 'views.content.show', 'data' => self::base('content', [['label' => 'Contenus', 'url' => '/content'], ['label' => $found['title'] ?? 'Introuvable', 'url' => '']]) + ['resource' => $found]];
            case 'forms':
                return ['view' => 'views.forms.demo', 'data' => self::base('forms', [['label' => 'Formulaires', 'url' => '/forms']])];
        }
        throw new \InvalidArgumentException("Page inconnue : $page");
    }
}

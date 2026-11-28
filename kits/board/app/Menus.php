<?php

declare(strict_types=1);

namespace App;

use App\Modules;
use Carrier\Menu\MenuDefinition;
use Carrier\Menu\MenuRegistry;
use Carrier\Menu\Menus as DefinesMenus;
use Carrier\Session\Session;
use Carrier\Terminal\Terminal;

/**
 * The board's structure. Each menu has art (or a generated screen), options with hotkeys, and
 * actions: goto() another menu, module() to run a feature, door() for a game, art() to show a
 * screen, call() for a closure, back() and logoff(). ACS strings gate menus and options.
 */
final class Menus implements DefinesMenus
{
    public function define(MenuRegistry $menus): void
    {
        // Before login: the matrix.
        $menus->define('matrix', function (MenuDefinition $menu) {
            $menu->title('Welcome')->art('matrix')->noHistory()->run(Modules\AutoLogin::class);
            $menu->option('L', 'Log in')->module(Modules\Login::class);
            $menu->option('A', 'Apply for an account')->goto('apply');
            $menu->option('W', "Who's online")->module(Modules\WhosOnline::class);
            $menu->option('G', 'Hang up')->logoff();
        });

        $menus->define('apply')->title('New user')->noHistory()->run(Modules\Apply::class)->forward('matrix');

        // After login: a short logon sequence, then the main menu.
        $menus->define('logon')->title('Logging on')
            ->show('logon', pause: true)
            ->run(Modules\NewMailCheck::class)
            ->run(Modules\Bulletins::class, ['newOnly' => true])
            ->run(Modules\Oneliners::class)
            ->run(Modules\LastCallers::class)
            ->forward('main');

        $menus->define('main', function (MenuDefinition $menu) {
            $menu->title('Main menu')->art('main');
            $menu->option('M', 'Message areas')->goto('messages');
            $menu->option('T', 'File areas')->goto('files');
            $menu->option('E', 'E-mail  (|NM new)')->module(Modules\Mail::class);
            $menu->option('C', 'Teleconference')->module(Modules\Teleconference::class);
            $menu->option('D', 'Door games')->goto('doors');
            $menu->option('O', 'Oneliners')->module(Modules\Oneliners::class);
            $menu->option('B', 'Bulletins')->module(Modules\Bulletins::class);
            $menu->option('V', 'Voting booth')->module(Modules\Voting::class);
            $menu->option('W', "Who's online")->module(Modules\WhosOnline::class);
            $menu->option('L', 'Last callers')->module(Modules\LastCallers::class);
            $menu->option('U', 'User list')->module(Modules\UserList::class);
            $menu->option('P', 'Page a node')->module(Modules\PageNode::class);
            $menu->option('Y', 'Page the sysop')->module(Modules\PageNode::class, ['sysop' => true]);
            $menu->option('F', 'Feedback to sysop')->module(Modules\Feedback::class);
            $menu->option('I', 'System info')->module(Modules\SystemInfo::class);
            $menu->option('S', 'Your settings')->module(Modules\Settings::class);
            $menu->option('!', 'Sysop menu')->goto('sysop')->acs('SY');
            $menu->option('G', 'Goodbye')->logoff();
        });

        $menus->define('messages', function (MenuDefinition $menu) {
            $menu->title('Messages · |MA');
            $menu->option('R', 'Read messages')->module(Modules\MessageReader::class);
            $menu->option('N', 'New message scan')->module(Modules\NewScan::class);
            $menu->option('P', 'Post a message')->module(Modules\MessagePost::class)->acs('SL20');
            $menu->option('A', 'Change area')->module(Modules\AreaSelect::class);
            $menu->option('Q', 'Back to main')->back();
        });

        $menus->define('files', function (MenuDefinition $menu) {
            $menu->title('Files · |FA');
            $menu->option('L', 'List files')->module(Modules\FileList::class);
            $menu->option('N', 'New files since last scan')->module(Modules\FileNewScan::class);
            $menu->option('U', 'Upload a file')->module(Modules\FileUpload::class)->acs('SL20');
            $menu->option('A', 'Change area')->module(Modules\FileAreaSelect::class);
            $menu->option('Q', 'Back to main')->back();
        });

        $menus->define('doors', function (MenuDefinition $menu) {
            $menu->title('Door games')->art('doors')->doors()->columns(1);
            $menu->option('Q', 'Back to main')->back();
        });

        $menus->define('sysop', function (MenuDefinition $menu) {
            $menu->title('Sysop')->acs('SY', fallback: 'main');
            $menu->option('U', 'User editor')->module(Modules\SysopUsers::class);
            $menu->option('B', 'Broadcast to all nodes')->module(Modules\SysopConsole::class, ['tool' => 'broadcast']);
            $menu->option('K', 'Kick a node')->module(Modules\SysopConsole::class, ['tool' => 'kick']);
            $menu->option('A', 'New message area')->module(Modules\SysopConsole::class, ['tool' => 'area']);
            $menu->option('F', 'Approve uploads')->module(Modules\SysopFiles::class, ['tool' => 'approve']);
            $menu->option('N', 'New file area')->module(Modules\SysopFiles::class, ['tool' => 'area']);
            $menu->option('L', 'System log')->module(Modules\SysopConsole::class, ['tool' => 'log']);
            $menu->option('Q', 'Back to main')->back();
        });

        // Hidden shortcuts that work on every menu.
        $menus->global('/W', "Who's online")->module(Modules\WhosOnline::class)->acs('LI');
        $menus->global('/P', 'Page')->module(Modules\PageNode::class)->acs('LI');
        $menus->global('/T', 'Time check')->acs('LI')->call(function (Session $session, Terminal $terminal) {
            $terminal->writeln("\r\n|07You have |15" . ($session->minutesLeft() ?? 'unlimited') . '|07 minutes left today.')->pause();
        });
        $menus->global('/G', 'Goodbye')->logoff();
    }
}

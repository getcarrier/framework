<?php

declare(strict_types=1);

namespace App\Seeders;

use App\Models\Conference;
use App\Models\FileArea;
use App\Models\FileEntry;
use App\Models\Message;
use App\Models\MessageArea;
use App\Models\Oneliner;
use App\Models\Poll;
use App\Models\PollOption;
use Carrier\Art\Sauce;
use Carrier\Config\BbsConfig;
use Carrier\Files\FilesConfig;
use Carrier\Files\Storage\StoreException;
use DateTimeImmutable;
use Tempest\Database\DatabaseSeeder;
use UnitEnum;

/** Message areas, a welcome thread, a poll, a few oneliners and file areas so the board isn't empty. */
final readonly class BoardSeeder implements DatabaseSeeder
{
    public function __construct(
        private BbsConfig $config,
        private FilesConfig $files,
    ) {
    }

    public function run(string|UnitEnum|null $database): void
    {
        $now = new DateTimeImmutable();
        $areas = [
            'general' => ['General', 'Talk about anything', [
                'lobby' => ['The Lobby', 'Say hello, introduce yourself', null],
                'offtopic' => ['Off Topic', 'Everything else', null],
                'sysop' => ['Sysop Lounge', 'For sysops only', 'SY'],
            ]],
            'tech' => ['Tech', 'Computers old and new', [
                'retro' => ['Retro Computing', 'DOS, Amiga, C64 and friends', null],
                'coding' => ['Coding', 'PHP, C, assembly, whatever you hack in', null],
                'bbsdev' => ['BBS Development', 'Building boards and doors', null],
            ]],
            'arts' => ['Arts', 'The scene', [
                'ansi' => ['ANSI Art', 'Share and critique art', null],
                'music' => ['Music', 'Trackers, chiptune, demoscene', null],
            ]],
        ];

        $sort = 0;

        foreach ($areas as $key => [$name, $description, $children]) {
            $conference = Conference::select()->where('key = ?', $key)->first()
                ?? Conference::create(key: $key, name: $name, description: $description, sort: $sort++);

            foreach ($children as $areaKey => [$areaName, $areaDescription, $acs]) {
                if (MessageArea::count()->where('key = ?', $areaKey)->execute() === 0) {
                    MessageArea::create(
                        conferenceId: $conference->id->value,
                        key: $areaKey,
                        name: $areaName,
                        description: $areaDescription,
                        acsRead: $acs,
                        acsWrite: $acs ?? 'SL20',
                        sort: $sort++,
                    );
                }
            }
        }

        $lobby = MessageArea::select()->where('key = ?', 'lobby')->first();

        if (Message::count()->where('areaId = ?', $lobby->id->value)->execute() === 0) {
            $welcome = Message::create(
                areaId: $lobby->id->value,
                fromName: $this->config->sysop,
                toName: 'All',
                subject: 'Welcome to ' . $this->config->name,
                body: "Pull up a chair. This board runs on Carrier, a PHP framework for BBSes,\n"
                    . "and it speaks telnet, SSH, rlogin and the web all at once.\n\n"
                    . "Post here to say hello. Tell us what you called back in the day, or\n"
                    . "what got you dialing in now.\n\n-- " . $this->config->sysop,
                createdAt: $now,
            );

            Message::create(
                areaId: $lobby->id->value,
                replyToId: $welcome->id->value,
                fromName: 'Ghost',
                toName: $this->config->sysop,
                subject: 'Re: Welcome to ' . $this->config->name,
                body: "> Tell us what you called back in the day\n\nA 2400 baud modem, a phone line shared with my parents, and a\nlot of LORD. Good to be back.",
                createdAt: $now,
            );
        }

        if (Poll::count()->execute() === 0) {
            $poll = Poll::create(question: 'How do you connect?', allowNewOptions: true, createdAt: $now);

            foreach (['SyncTERM', 'NetRunner', 'PuTTY / plain telnet', 'SSH from a modern terminal', 'The web terminal'] as $text) {
                PollOption::create(pollId: $poll->id->value, text: $text);
            }
        }

        if (Oneliner::count()->execute() === 0) {
            foreach ([['Ghost', 'first! ...or so it says'], ['Phosphor', 'the green glow never really left'], ['NoCarrier', '+++ATH0']] as [$handle, $text]) {
                Oneliner::create(handle: $handle, text: $text, createdAt: $now);
            }
        }

        $this->fileAreas($now);
    }

    /** Three file areas; the ANSI art area starts with the board's own screens. */
    private function fileAreas(DateTimeImmutable $now): void
    {
        $areas = [
            'uploads' => ['Uploads', 'Anything goes: utilities, demos, text files', null, null],
            'art' => ['ANSI Art', 'Screens and packs, in .ans, .asc, .xb or .zip', null, 'ans,asc,utf8ans,pipe,xb,zip,png'],
            'sysop' => ['Sysop', 'For sysops only', 'SY', null],
        ];
        $sort = 0;

        foreach ($areas as $key => [$name, $description, $acs, $extensions]) {
            if (FileArea::count()->where('key = ?', $key)->execute() === 0) {
                FileArea::create(
                    key: $key,
                    name: $name,
                    description: $description,
                    folder: $key,
                    acsList: $acs,
                    acsUpload: $acs ?? 'SL20',
                    extensions: $extensions,
                    sort: $sort++,
                );
            }
        }

        $art = FileArea::select()->where('key = ?', 'art')->first();

        if ($art === null || FileEntry::count()->where('areaId = ?', $art->id->value)->execute() > 0) {
            return;
        }

        foreach (glob($this->config->resources('themes') . '/*/art/*.ans') ?: [] as $path) {
            $theme = basename(dirname($path, 2));
            $name = ($theme === 'default' ? '' : "{$theme}-") . basename($path);
            $bytes = (string) file_get_contents($path);
            $sauce = Sauce::read($bytes);

            try {
                $this->files->store($art->store)->put($art->pathFor($name), $path);
            } catch (StoreException) {
                return;
            }

            FileEntry::create(
                areaId: $art->id->value,
                name: $name,
                size: strlen($bytes),
                sha256: hash('sha256', $bytes),
                description: trim(($sauce?->title ?: ucfirst(pathinfo($path, PATHINFO_FILENAME))) . " screen of the {$theme} theme"),
                uploaderHandle: $this->config->sysop,
                createdAt: $now,
            );
        }
    }
}

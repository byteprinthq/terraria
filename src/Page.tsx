import { PageHeading, ServerContentBlock, Spinner, usePanelLocation, useServerPermission } from '@pterodactyl/sdk';
import { useEffect, useState, type ComponentType } from 'react';
import { Added } from './Added';
import { useRead, type Overview as Data } from './api';
import { More } from './More';
import { Overview } from './Overview';
import { Players } from './Players';
import { Settings } from './Settings';
import { useWords } from './words';
import { Version } from './Version';
import { Worlds } from './Worlds';

export type Go = (part: string) => void;

const parts: Record<string, ComponentType<{ go: Go }>> = { overview: Overview, settings: Settings, players: Players, worlds: Worlds, mods: Added, version: Version, more: More };

const asked = () => new URLSearchParams(location.hash.slice(1)).get('part') ?? '';

export default function Page() {
    const { t, silent, dir } = useWords();
    const list = useServerPermission('file.read');
    const content = useServerPermission('file.read-content');
    const reads = list && content;
    const settings = useServerPermission('ext.terraria.settings');
    const players = useServerPermission('ext.terraria.players');
    const accounts = useServerPermission('ext.terraria.accounts');
    const worlds = useServerPermission('ext.terraria.worlds');
    const mods = useServerPermission('ext.terraria.mods');
    const version = useServerPermission('ext.terraria.version');
    const act = useServerPermission('ext.terraria.act');
    const restart = useServerPermission('ext.terraria.restart');
    const { data } = useRead<Data>('overview', 'overview', { every: 15_000 });
    // The plain server takes no mods, so it has no page for them.
    const takes = data !== undefined && data.kind !== 'vanilla';
    const open = ['overview', reads && settings && 'settings', reads && (players || accounts) && 'players', reads && worlds && 'worlds', reads && mods && takes && 'mods', reads && version && 'version', (act || restart || players) && 'more'].filter((one) => typeof one === 'string');
    const [chosen, setChosen] = useState(asked);
    const part = open.includes(chosen) ? chosen : 'overview';
    const Part = parts[part]!;
    // On a phone the tabs scroll sideways.
    useEffect(() => {
        document.getElementById(`terrx-tab-${part}`)?.scrollIntoView({ block: 'nearest', inline: 'nearest' });
    }, [part, silent]);
    // Back, forward and links from elsewhere (the menu, the search) change only the address.
    const place = usePanelLocation();
    useEffect(() => {
        let here = true;
        const read = () => here && setChosen(asked());
        // The panel tells so a moment before the browser has the new address: that is read right after.
        queueMicrotask(read);
        addEventListener('popstate', read);
        addEventListener('hashchange', read);
        return () => {
            here = false;
            removeEventListener('popstate', read);
            removeEventListener('hashchange', read);
        };
    }, [place]);
    const go: Go = (to) => {
        if (to === part) return;
        setChosen(to);
        // A step of its own in the browser's history: back leads to the part before.
        history.pushState(history.state, '', `#part=${to}`);
    };

    // On a slow panel the words take a while. The sign says that something comes.
    if (silent) return <div className='terrx-waiting'><Spinner /></div>;

    return (
        <ServerContentBlock title={t('title')}>
            <div dir={dir} className='terrx-page'>
                <PageHeading title={t('title')} description={t('about')} />
                <div role='tablist' data-game-parts aria-label={t('title')} className='terrx-tabs'>
                    {open.map((one, n) => (
                        <button
                            key={one}
                            type='button'
                            role='tab'
                            id={`terrx-tab-${one}`}
                            aria-selected={part === one}
                            aria-controls='terrx-part'
                            tabIndex={part === one ? 0 : -1}
                            className='terrx-tab'
                            onClick={() => go(one)}
                            onKeyDown={(event) => {
                                const right = getComputedStyle(event.currentTarget).direction === 'rtl' ? -1 : 1;
                                const step = event.key === 'ArrowRight' ? right : event.key === 'ArrowLeft' ? -right : 0;
                                if (!step) return;
                                const next = open[(n + step + open.length) % open.length]!;
                                go(next);
                                document.getElementById(`terrx-tab-${next}`)?.focus();
                            }}
                        >
                            {t(one === 'mods' && data?.kind === 'tshock' ? 'tabs.plugins' : `tabs.${one}`)}
                        </button>
                    ))}
                </div>
                <div role='tabpanel' id='terrx-part' aria-labelledby={`terrx-tab-${part}`} key={part} className='terrx-part'>
                    <Part go={go} />
                </div>
            </div>
        </ServerContentBlock>
    );
}

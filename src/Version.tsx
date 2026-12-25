import { Alert, Button, Card, Select, useServerPermission } from '@pterodactyl/sdk';
import { useEffect, useState } from 'react';
import { useApi, useChange, useRead, type Changing, type Versions as Data } from './api';
import { Ask, Line, Pending, Quiet } from './ui';
import { exactly, useWords } from './words';

const STEPS = ['fetch', 'unpack', 'check', 'keep', 'swap'];
const plain = (version: string | null) => (version ?? '').replace(/^v/i, '').replace(/(\.0)+$/, '');

export function Version() {
    const { t, locale } = useWords();
    const api = useApi();
    const create = useServerPermission('file.create');
    const update = useServerPermission('file.update');
    const remove = useServerPermission('file.delete');
    const writes = create && update && remove;
    const query = useRead<Data>('version', 'version', { every: 60_000 });
    const [chosen, setChosen] = useState<string | null>(null);
    const [asks, setAsks] = useState<'change' | 'back' | null>(null);
    const act = useChange('version', (api, what: 'change' | 'back') => (what === 'back' ? api.send<Data>('post', 'version/back') : api.send<Data>('post', 'version', { version })), () => setAsks(null));
    const data = query.data;
    const works = data?.change?.state === 'running';
    // Only while it works, and only our own table is asked.
    const now = useRead<{ change: Changing | null }>('version-now', 'version/now', { every: 2500, enabled: works });
    const state = now.data?.change;
    useEffect(() => {
        if (works && state && state.id === data?.change?.id && state.state !== 'running') void api.client.invalidateQueries({ queryKey: api.key('version') });
    }, [works, state, data, api]);
    if (!data) return <Pending error={query.error} again={() => query.refetch()} />;
    const change = works && state && state.id === data.change!.id ? state : data.change;
    const off = data.state === 'offline';
    const all = data.all ?? [];
    const version = chosen ?? data.newest ?? all[0]?.version ?? '';
    const same = plain(version) === plain(data.now);
    const older = data.now !== null && version !== '' && plain(version).localeCompare(plain(data.now), 'en', { numeric: true }) < 0;
    const percent = change ? Math.round(Math.max(0, STEPS.indexOf(change.step)) * 20 + (change.step === 'fetch' && change.size ? (20 * change.got) / change.size : 0)) : 0;

    return (
        <div className='terrx-stack'>
            {change?.state === 'running' && (
                <Card title={t(change.step === 'back' ? 'version.going_back' : 'version.working', { version: change.version })}>
                    <div className='terrx-moving'>
                        <progress max={100} value={change.step === 'back' ? undefined : percent} aria-label={t(`version.step_${change.step}`)} />
                        <Quiet>{t(`version.step_${change.step}`)}</Quiet>
                    </div>
                </Card>
            )}
            {change?.state === 'halted' && (
                <Alert type='warning' title={t('version.halted', { version: change.version })}>
                    <p>{t(`stops.${change.why ?? 'node'}`)}</p>
                    {writes && <Button disabled={!off} isLoading={act.isPending} onClick={() => act.mutate('back')}>{t('version.go_on')}</Button>}
                </Alert>
            )}
            {change?.state === 'failed' && <Alert type='warning' title={t('version.failed', { version: change.version })}>{t(`stops.${change.why ?? 'node'}`)}</Alert>}
            <Card title={t('version.title')}>
                <dl className='terrx-facts'>
                    <div><dt>{t('version.now')}</dt><dd><bdi dir='ltr'>{data.now ?? t('overview.unknown')}</bdi></dd></div>
                    <div><dt>{t('version.newest')}</dt><dd><bdi dir='ltr'>{data.newest?.replace(/^v/, '') ?? t('overview.unknown')}</bdi></dd></div>
                </dl>
                {data.all === null ? (
                    <Quiet>{t('version.away')}</Quiet>
                ) : !data.open ? (
                    <Quiet>{t('stops.plan')}</Quiet>
                ) : writes ? (
                    <>
                        <Line id='terrx-version' label={t('version.which')} help={t('version.about')}>
                            <Select id='terrx-version' value={version} onChange={(value) => setChosen(String(value))} options={all.map((one) => ({ value: one.version, label: [one.version.replace(/^v/, ''), one.game && one.game !== one.version ? `Terraria ${one.game}` : '', one.preview ? t('version.preview') : ''].filter(Boolean).join(', ') }))} />
                        </Line>
                        <Button disabled={!off || same || works || change?.state === 'halted'} onClick={() => { act.reset(); setAsks('change'); }}>{t(same ? 'version.same' : 'version.change')}</Button>
                        {!off && <Quiet>{t('version.off_first')}</Quiet>}
                    </>
                ) : null}
            </Card>
            {data.back && change && writes && (
                <Card title={t('version.back')}>
                    <Quiet>{t('version.back_about', { version: change.was ?? t('overview.unknown'), time: exactly(new Date(change.at * 1000).toISOString(), locale) })}</Quiet>
                    <Button isSecondary color='grey' className='terrx-text' disabled={!off} onClick={() => { act.reset(); setAsks('back'); }}>{t('version.back')}</Button>
                </Card>
            )}
            <Ask open={asks !== null} title={asks === 'back' ? t('version.back') : t('version.ask', { version })} go={t(asks === 'back' ? 'version.back' : 'version.change')} pending={act.isPending} error={act.error} onClose={() => setAsks(null)} onGo={() => act.mutate(asks!)}>
                <p>{t(asks === 'back' ? 'version.back_ask' : 'version.ask_about')}</p>
                {(asks === 'back' || older) && <p>{t('version.older')}</p>}
            </Ask>
        </div>
    );
}

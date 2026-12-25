import { Alert, Button, Card, Input, toast, useServerPermission } from '@pterodactyl/sdk';
import { useRef, useState } from 'react';
import { upload, useApi, useChange, useRead, type Copy, type World, type Worlds as Data, type WorldEntry } from './api';
import { Ask, Line, Name, Pending, Picks, Quiet, Row, Small } from './ui';
import { ago, exactly, listed, useWords } from './words';

export const bytes = (size: number, locale: string) => {
    const [unit, by] = size >= 1048576 ? (['megabyte', 1048576] as const) : (['kilobyte', 1024] as const);
    return new Intl.NumberFormat(locale, { style: 'unit', unit, maximumFractionDigits: 1 }).format(size / by);
};

type Doing = { what: 'choose' | 'double' | 'away' | 'repair'; file: string } | { what: 'back' | 'forget'; copy: Copy };

export function Worlds() {
    const { t, locale, problem } = useWords();
    const api = useApi();
    const create = useServerPermission('file.create');
    const update = useServerPermission('file.update');
    const remove = useServerPermission('file.delete');
    const writes = create && update;
    const query = useRead<Data>('worlds', 'worlds', { every: 60_000 });
    const [doing, setDoing] = useState<Doing | null>(null);
    const [to, setTo] = useState('');
    const [making, setMaking] = useState(false);
    const [sent, setSent] = useState<number | null>(null);
    const picker = useRef<HTMLInputElement>(null);
    const act = useChange('worlds', (api, _: void) => {
        const now = doing!;
        if ('copy' in now) return api.send<Data>(now.what === 'back' ? 'post' : 'delete', `copies/${now.copy.id}`);
        return api.send<Data>('post', `worlds/${now.what}`, { file: now.file, to });
    }, () => { toast.success(t(`worlds.done_${doing!.what}`)); setDoing(null); });
    const keep = useChange('worlds', (api, file: string) => api.send<Data>('post', 'worlds/keep', { file }), () => toast.success(t('worlds.done_keep')));
    const link = useChange<{ url: string }, { file?: string; copy?: string; mods?: 1 }>(null, (api, params) => api.get('worlds/link', params), ({ url }) => { window.location.assign(url); });
    const take = useChange('worlds', async (api, files: File[]) => {
        const world = files.find((one) => /\.wld$/i.test(one.name));
        if (!world) throw Object.assign(new Error(), { response: { status: 422, data: { stop: 'not_a_world' } } });
        // The part of the mods has to be named like its world, or the game does not find it.
        const twin = files.find((one) => one.name.toLowerCase() === world.name.toLowerCase().replace(/\.wld$/, '.twld'));
        setSent(0);
        await upload(api, 'worlds/upload', twin ? [world, twin] : [world], setSent);
        return api.send<Data>('post', 'worlds/take', { file: world.name, to: world.name.replace(/\.wld$/i, '').replace(/[^A-Za-z0-9 _.-]/g, '_').slice(0, 40) });
    }, () => toast.success(t('worlds.done_take')));

    const data = query.data;
    if (!data) return <Pending error={query.error} again={() => query.refetch()} />;
    const off = data.state === 'offline';
    const waits = act.isPending || keep.isPending || take.isPending;
    const begin = (next: Doing) => { act.reset(); setTo('file' in next ? `${next.file.slice(0, 35)}-2` : ''); setDoing(next); };
    const facts = (world: World | null, rest: string[]) => listed([
        ...(world ? [...(world.name ? [`\u2068${world.name}\u2069`] : []), t(`size.${world.width <= 4200 ? 1 : world.width <= 6400 ? 2 : 3}`), t(`mode.${world.mode}`), t(`evil.${world.evil}`), ...(world.seed ? [t('worlds.seed_is', { seed: world.seed })] : [])] : []),
        ...rest,
    ], locale);
    const line = (one: WorldEntry) => {
        const broken = one.looked && !one.about?.whole;
        return (
            <Row key={one.file} tone={broken ? 'bad' : one.active ? 'good' : 'off'} title={<><Name>{one.file}</Name>{one.active && <span className='terrx-tag'>{t('worlds.active')}</span>}</>} about={broken ? t('worlds.broken') : facts(one.about, [bytes(one.size, locale), ago(one.changed, locale)])}>
                {writes && !one.active && data.can.switch && !broken && <Small disabled={waits} onClick={() => begin({ what: 'choose', file: one.file })}>{t('worlds.choose')}</Small>}
                {writes && broken && one.back && remove && <Small disabled={waits || !off} onClick={() => begin({ what: 'repair', file: one.file })}>{t('worlds.repair')}</Small>}
                {writes && !broken && <Small disabled={waits} onClick={() => keep.mutate(one.file)}>{t('worlds.keep')}</Small>}
                {writes && !broken && <Small disabled={waits} onClick={() => begin({ what: 'double', file: one.file })}>{t('worlds.double')}</Small>}
                <Small disabled={link.isPending} onClick={() => link.mutate({ file: one.file })}>{t('worlds.download')}</Small>
                {one.mods && <Small disabled={link.isPending} onClick={() => link.mutate({ file: one.file, mods: 1 })}>{t('worlds.download_mods')}</Small>}
                {writes && remove && <Small disabled={waits || !off} onClick={() => begin({ what: 'away', file: one.file })}>{t('worlds.away')}</Small>}
            </Row>
        );
    };
    const missing = data.next !== null && !data.worlds.some((one) => one.active);

    return (
        <div className='terrx-stack'>
            {missing && <Alert type='info' title={t('worlds.missing', { name: data.next! })}>{t('worlds.missing_about')}</Alert>}
            <Card title={t('worlds.title')}>
                {data.worlds.length === 0 ? <Quiet>{t('worlds.none')}</Quiet> : <ul className='terrx-rows'>{data.worlds.map(line)}</ul>}
                {!off && <Quiet>{t('worlds.on')}</Quiet>}
                {writes && data.why && <Quiet>{t(data.why === 'startup' ? 'stops.startup' : 'worlds.fixed')}</Quiet>}
                {writes && (
                    <div className='terrx-row'>
                        {data.can.switch && <Button disabled={waits} onClick={() => setMaking(true)}>{t('worlds.make')}</Button>}
                        <Button isSecondary color='grey' className='terrx-text' isLoading={take.isPending} onClick={() => picker.current?.click()}>{t('worlds.upload')}</Button>
                        <input ref={picker} hidden type='file' multiple accept='.wld,.twld' onChange={(event) => { const files = [...(event.target.files ?? [])]; event.target.value = ''; if (files.length) take.mutate(files); }} />
                        {take.isPending && sent !== null && <Quiet>{t('worlds.sent', { percent: sent })}</Quiet>}
                    </div>
                )}
                {!!(keep.error ?? take.error ?? link.error) && <p role='alert' className='terrx-wrong'>{problem(keep.error ?? take.error ?? link.error)}</p>}
            </Card>
            <Card title={t('worlds.copies')}>
                <Quiet>{t('worlds.copies_about')}</Quiet>
                {data.copies.length === 0 ? <Quiet>{t('worlds.no_copies')}</Quiet> : (
                    <ul className='terrx-rows'>
                        {data.copies.map((one) => (
                            <Row key={one.id} tone={one.good ? 'off' : 'bad'} title={<><Name>{one.world || t('overview.unknown')}</Name><span className='terrx-tag'>{exactly(new Date(one.at * 1000).toISOString(), locale)}</span></>} about={listed([t(`why.${one.why}`), ...(one.by ? [`\u2068${one.by}\u2069`] : []), bytes(one.size, locale), ...(one.good ? [] : [t('worlds.copy_broken')])], locale)}>
                                {writes && remove && one.good && <Small disabled={waits || !off} onClick={() => begin({ what: 'back', copy: one })}>{t('worlds.back')}</Small>}
                                {one.world && <Small disabled={link.isPending} onClick={() => link.mutate({ copy: one.id })}>{t('worlds.download')}</Small>}
                                {remove && <Small disabled={waits} onClick={() => begin({ what: 'forget', copy: one })}>{t('delete')}</Small>}
                            </Row>
                        ))}
                    </ul>
                )}
            </Card>
            <Ask open={doing !== null} title={doing ? t(`worlds.ask_${doing.what}`, { name: 'copy' in doing ? doing.copy.world : doing.file }) : ''} go={doing ? t(doing.what === 'forget' ? 'delete' : `worlds.${doing.what}`) : ''} danger={doing?.what === 'forget' || doing?.what === 'away'} disabled={doing?.what === 'double' && !to.trim()} pending={act.isPending} error={act.error} onClose={() => setDoing(null)} onGo={() => act.mutate()}>
                {doing && <p>{t(`worlds.${doing.what}_about`)}</p>}
                {doing?.what === 'double' && <Line id='terrx-double' label={t('worlds.name')}><Input id='terrx-double' dir='ltr' maxLength={40} value={to} onChange={(event) => setTo(event.target.value)} /></Line>}
            </Ask>
            {making && <Make data={data} close={() => setMaking(false)} done={(next) => { api.client.setQueryData(api.key('worlds'), next); setMaking(false); toast.success(t('worlds.done_make')); }} />}
        </div>
    );
}

function Make({ data, close, done }: { data: Data; close: () => void; done: (data: Data) => void }) {
    const { t } = useWords();
    const [name, setName] = useState('');
    const [size, setSize] = useState(1);
    const [difficulty, setDifficulty] = useState(0);
    const [evil, setEvil] = useState(0);
    const [seed, setSeed] = useState('');
    const make = useChange('worlds', (api, _: void) => api.send<Data>('post', 'worlds', { name: name.trim(), size, difficulty, evil, seed }), done);
    const { can } = data;
    return (
        <Ask open title={t('worlds.make')} go={t('worlds.make')} pending={make.isPending} error={make.error} disabled={!name.trim()} onClose={close} onGo={() => make.mutate()}>
            <Line id='terrx-world-name' label={t('worlds.name')} help={t('worlds.name_about')}>
                <Input id='terrx-world-name' dir='ltr' maxLength={40} value={name} onChange={(event) => setName(event.target.value)} />
            </Line>
            {(can.size || can.seed) && <Picks label={t('worlds.size')} value={size} onChange={setSize} options={[1, 2, 3].map((one) => ({ value: one, label: t(`size.${one}`) }))} />}
            {(can.difficulty || can.seed) && <Picks label={t('worlds.difficulty')} value={difficulty} onChange={setDifficulty} options={[0, 1, 2, 3].map((one) => ({ value: one, label: t(`mode.${one}`) }))} />}
            {difficulty === 3 && <Quiet>{t('worlds.journey')}</Quiet>}
            {can.seed ? (
                <>
                    <Picks label={t('worlds.evil')} value={evil} onChange={setEvil} options={[{ value: 0, label: t('evil.any') }, { value: 1, label: t('evil.corruption') }, { value: 2, label: t('evil.crimson') }]} />
                    <Line id='terrx-seed' label={t('worlds.seed')} help={t('worlds.seed_about')}>
                        <Input id='terrx-seed' dir='ltr' maxLength={40} value={seed} onChange={(event) => setSeed(event.target.value)} />
                    </Line>
                </>
            ) : (
                <Quiet>{t('worlds.no_seed')}</Quiet>
            )}
            <Quiet>{t('worlds.make_about')}</Quiet>
        </Ask>
    );
}

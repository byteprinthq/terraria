import { Alert, Button, Card, toast, useServerPermission } from '@pterodactyl/sdk';
import { useRef, useState } from 'react';
import { upload, useChange, useRead, type Added as Data } from './api';
import { Ask, Name, Pending, Quiet, Row, Small } from './ui';
import { listed, useWords } from './words';
import { bytes } from './Worlds';

/** Mods of tModLoader, plugins of TShock. */
export function Added() {
    const { t, locale, problem } = useWords();
    const create = useServerPermission('file.create');
    const update = useServerPermission('file.update');
    const remove = useServerPermission('file.delete');
    const writes = create && update;
    const query = useRead<Data>('added', 'added');
    const [gone, setGone] = useState<string | null>(null);
    const [sent, setSent] = useState(0);
    const picker = useRef<HTMLInputElement>(null);
    const turn = useChange('added', (api, value: { id: string; on: boolean }) => api.send<Data>('put', 'added', value));
    const drop = useChange('added', (api, id: string) => api.send<Data>('post', 'added/drop', { id }), () => { setGone(null); toast.success(t('added_page.gone')); });
    const take = useChange('added', async (api, files: File[]) => {
        setSent(0);
        await upload(api, 'added/upload', files, setSent);
        let last: Data | undefined;
        for (const file of files) last = await api.send<Data>('post', 'added/take', { file: file.name });
        return last!;
    }, () => toast.success(t('added_page.taken')));
    const data = query.data;
    if (!data) return <Pending error={query.error} again={() => query.refetch()} />;
    const which = data.kind === 'tshock' ? 'plugins' : 'mods';
    const waits = turn.isPending || take.isPending;
    return (
        <div className='terrx-stack'>
            {!data.readable && <Alert type='warning'>{t('added_page.unreadable')}</Alert>}
            {data.state !== 'offline' && <Alert type='info'>{t('added_page.running')}</Alert>}
            <Card title={t(`tabs.${which}`)}>
                {data.list.length === 0 ? <Quiet>{t(`added_page.no_${which}`)}</Quiet> : (
                    <ul className='terrx-rows'>
                        {data.list.map((one) => (
                            <Row
                                key={one.id}
                                tone={one.size === null || !one.good || (one.on && one.missing.length > 0) ? 'bad' : one.on ? 'good' : 'off'}
                                title={<><Name>{one.title}</Name>{one.version && <span className='terrx-tag'><bdi dir='ltr'>{one.version}</bdi></span>}</>}
                                about={one.size === null ? t('added_page.not_there') : !one.good ? t(`added_page.bad_${which}`) : listed([...(one.author ? [`\u2068${one.author}\u2069`] : []), bytes(one.size, locale), ...(one.loader ? [t('added_page.made_for', { version: one.loader })] : []), ...(one.missing.length ? [t('added_page.needs', { names: listed(one.missing, locale) })] : [])], locale)}
                            >
                                {writes && data.readable && (data.open || one.on) && <Small disabled={waits || (one.size === null && !one.on)} aria-pressed={one.on} onClick={() => turn.mutate({ id: one.id, on: !one.on })}>{t(one.on ? 'added_page.turn_off' : 'added_page.turn_on')}</Small>}
                                {writes && remove && <Small disabled={waits} onClick={() => { drop.reset(); setGone(one.id); }}>{t('added_page.drop')}</Small>}
                            </Row>
                        ))}
                    </ul>
                )}
                {!data.open && <Quiet>{t('added_page.closed')}</Quiet>}
                {writes && data.open && (
                    <div className='terrx-row'>
                        <Button isLoading={take.isPending} onClick={() => picker.current?.click()}>{t(`added_page.upload_${which}`)}</Button>
                        <input ref={picker} hidden multiple type='file' accept={data.kind === 'tshock' ? '.dll' : '.tmod'} onChange={(event) => { const files = [...(event.target.files ?? [])]; event.target.value = ''; if (files.length) take.mutate(files); }} />
                        {take.isPending && <Quiet>{t('worlds.sent', { percent: sent })}</Quiet>}
                    </div>
                )}
                {!!(turn.error ?? take.error) && <p role='alert' className='terrx-wrong'>{problem(turn.error ?? take.error)}</p>}
            </Card>
            <Card title={t('added_page.where')}>
                <p>{t(`added_page.where_${which}`)}</p>
                <Quiet>{t(`added_page.safe_${which}`)}</Quiet>
            </Card>
            <Ask open={gone !== null} title={t('added_page.ask', { name: gone ?? '' })} go={t('added_page.drop')} danger pending={drop.isPending} error={drop.error} onClose={() => setGone(null)} onGo={() => drop.mutate(gone!)}>
                <p>{t(`added_page.ask_${which}`)}</p>
            </Ask>
        </div>
    );
}

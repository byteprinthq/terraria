import { Alert, Button, Card, Input, Select, Switch, toast, useServerPermission } from '@pterodactyl/sdk';
import { useState } from 'react';
import { useApi, useChange, useRead, type Field, type Kind, type Sheet, type Value } from './api';
import { Ask, Dot, Name, Pending, Quiet } from './ui';
import { exactly, useWords } from './words';

/** "KickOnDamageThresholdBroken" as "Kick on damage threshold broken": the names of the game, made readable. */
export const label = (key: string) => {
    const words = key.replace(/([a-z0-9])([A-Z])/g, '$1 $2').replace(/([A-Z]+)([A-Z][a-z])/g, '$1 $2').replace(/_/g, ' ');
    return words.charAt(0).toUpperCase() + words.slice(1).replace(/ ([A-Z])(?=[a-z])/g, (_, letter: string) => ` ${letter.toLowerCase()}`);
};

interface Index {
    kind: Kind;
    state: string;
    sheets: { id: string; path: string | null }[];
}
interface Saved {
    sheet: Sheet;
    names: string[];
    live: boolean;
    restart: boolean;
}

const GROUPS = ['server', 'journey', 'join', 'accounts', 'world', 'cheats', 'chat', 'saving', 'other'];

export function Settings() {
    const { t } = useWords();
    const query = useRead<Index>('settings', 'settings');
    const [chosen, setChosen] = useState<string | null>(null);
    const data = query.data;
    if (!data) return <Pending error={query.error} again={() => query.refetch()} />;
    const id = data.sheets.some((one) => one.id === chosen) ? chosen! : data.sheets[0]!.id;
    const name = (one: string) => (one.startsWith('mod:') ? t('settings.of_mod', { name: one.slice(4) }) : t(`settings.sheet_${one}`));
    return (
        <div className='terrx-stack'>
            {data.sheets.length > 1 && (
                <div className='terrx-line'>
                    <label htmlFor='terrx-sheet'>{t('settings.which')}</label>
                    <Select id='terrx-sheet' value={id} onChange={(value) => setChosen(String(value))} options={data.sheets.map((one) => ({ value: one.id, label: name(one.id) }))} />
                </div>
            )}
            {data.kind === 'tmodloader' && data.sheets.length === 1 && <Quiet>{t('settings.no_mods')}</Quiet>}
            <Form key={id} id={id} />
        </div>
    );
}

function Form({ id }: { id: string }) {
    const { t, locale, dir } = useWords();
    const api = useApi();
    const create = useServerPermission('file.create');
    const update = useServerPermission('file.update');
    const query = useRead<Sheet>(`sheet:${id}`, 'settings/sheet', { params: { sheet: id } });
    const [values, setValues] = useState<Record<string, Value>>({});
    const [search, setSearch] = useState('');
    const [review, setReview] = useState(false);
    const [back, setBack] = useState(false);
    const took = (saved: Saved) => {
        api.client.setQueryData(api.key(`sheet:${id}`), saved.sheet);
        setValues({});
        setReview(false);
        setBack(false);
        toast.success(t(saved.names.length === 0 ? 'settings.same' : saved.live ? 'settings.live' : saved.restart ? 'settings.at_restart' : 'settings.saved'));
    };
    const save = useChange(null, (api, _: void) => api.send<Saved>('put', 'settings/sheet', { sheet: id, sum: query.data!.sum, values: Object.fromEntries(changed.map((one) => [one.key, values[one.key]])) }), took);
    const undo = useChange(null, (api, _: void) => api.send<Saved>('post', 'settings/undo', { sheet: id }), took);
    const data = query.data;
    if (!data) return <Pending error={query.error} again={() => query.refetch()} />;
    if (!data.readable) return <Alert type='warning' title={t('settings.unreadable')}>{t('settings.unreadable_about', { path: data.path ?? '' })}</Alert>;
    if (!data.made && id !== 'server') return <Alert type='info' title={t('settings.none')}>{t('settings.none_about', { path: data.path ?? '' })}</Alert>;

    const changed = data.fields.filter((one) => one.key in values && (one.kind === 'secret' || values[one.key] !== one.value));
    const wrong = changed.filter((one) => {
        const value = values[one.key];
        if (one.kind !== 'number' && one.kind !== 'decimal') return false;
        return typeof value !== 'number' || !Number.isFinite(value) || (one.kind === 'number' && !Number.isInteger(value)) || (one.min !== null && value < one.min) || (one.max !== null && value > one.max);
    });
    const about = (one: Field) => one.help ?? (id === 'server' ? t(one.key.startsWith('journey') ? 'server.journey' : `server.${one.key}`) : '');
    const named = (one: Field) => (id === 'server' && !one.key.startsWith('journey') ? t(`server.name_${one.key}`) : label(one.key.replace('journeypermission_', '')));
    const said = (one: Field, value: Value) => {
        if (one.kind === 'secret') return t(value ? 'settings.new_secret' : 'settings.no_secret');
        if (one.kind === 'switch') return t(value ? 'on' : 'off');
        if (one.kind === 'choice') return choice(one, String(value));
        return value === null || value === '' ? t('settings.empty') : String(value);
    };
    const choice = (one: Field, value: string) => {
        if (one.key.startsWith('journey')) return t(`choice.journey_${value}`);
        if (one.key === 'secure' || one.key === 'upnp') return t(value === '1' ? 'on' : 'off');
        if (one.key === 'PvPMode' || one.key === 'ForceTime') return ['normal', 'always', 'disabled', 'pvpwithnoteam', 'day', 'night'].includes(value) ? t(`choice.${value}`) : value;
        return value;
    };
    const needle = search.trim().toLowerCase();
    const shown = data.fields.filter((one) => !needle || `${one.key} ${named(one)} ${about(one)}`.toLowerCase().includes(needle));
    const groups = GROUPS.filter((group) => shown.some((one) => (one.group ?? 'other') === group));
    const writes = create && update;

    const field = (one: Field) => {
        const value = one.key in values ? values[one.key]! : one.value;
        const set = (next: Value) => setValues({ ...values, [one.key]: next });
        const htmlId = `terrx-f-${one.key.replace(/\W/g, '_')}`;
        const open = one.open && writes;
        return (
            <div key={one.key} className='terrx-field'>
                <div className='terrx-about'>
                    <label htmlFor={one.kind === 'switch' ? undefined : htmlId}>
                        {changed.includes(one) && <Dot tone='warn' />}
                        <bdi dir={id === 'server' && !one.key.startsWith('journey') ? undefined : 'ltr'}>{named(one)}</bdi>
                    </label>
                    {about(one) && <Quiet>{about(one)}</Quiet>}
                    {!one.open && <Quiet>{t(one.why === 'startup' ? 'stops.startup' : 'settings.fixed')}</Quiet>}
                </div>
                <div className='terrx-control'>
                    {one.kind === 'switch' ? (
                        <Switch checked={value === true} disabled={!open} onChange={set} label={t(value ? 'on' : 'off')} />
                    ) : one.kind === 'choice' ? (
                        <Select id={htmlId} disabled={!open} value={String(value ?? one.choices![0])} onChange={(next) => set(String(next))} options={one.choices!.map((each) => ({ value: each, label: choice(one, each) }))} />
                    ) : one.kind === 'colour' ? (
                        <input id={htmlId} type='color' className='terrx-colour' disabled={!open} value={String(value)} onChange={(event) => set(event.target.value)} />
                    ) : one.kind === 'number' || one.kind === 'decimal' ? (
                        <Input id={htmlId} type='number' dir='ltr' disabled={!open} min={one.min ?? undefined} max={one.max ?? undefined} step={one.kind === 'number' ? 1 : 'any'} aria-invalid={wrong.includes(one)} value={value === null ? '' : String(value)} onChange={(event) => set(event.target.value === '' ? null : Number(event.target.value))} />
                    ) : one.kind === 'secret' ? (
                        <>
                            {/* What is set now is never sent to the browser. */}
                            <Input id={htmlId} type='password' autoComplete='new-password' maxLength={64} disabled={!open} placeholder={t(one.set ? 'settings.is_set' : 'settings.not_set')} value={String(values[one.key] ?? '')} onChange={(event) => (event.target.value === '' ? setValues(Object.fromEntries(Object.entries(values).filter(([key]) => key !== one.key))) : set(event.target.value))} />
                            {one.set && open && <button type='button' className='terrx-link' onClick={() => set('')}>{t('settings.take_secret')}</button>}
                        </>
                    ) : (
                        <Input id={htmlId} dir='auto' maxLength={500} disabled={!open} value={String(value ?? '')} onChange={(event) => set(event.target.value)} />
                    )}
                </div>
            </div>
        );
    };

    return (
        <>
            <div className='terrx-bar'>
                {data.fields.length > 10 && <Input type='search' aria-label={t('settings.search')} placeholder={t('settings.search')} value={search} onChange={(event) => setSearch(event.target.value)} />}
                {data.back !== null && writes && <Button isSecondary color='grey' className='terrx-text' onClick={() => { undo.reset(); setBack(true); }}>{t('settings.back')}</Button>}
            </div>
            {groups.length === 0 && <Quiet>{t('settings.nothing')}</Quiet>}
            {groups.map((group) => (
                <Card key={group} title={id.startsWith('mod:') ? id.slice(4) : t(`group.${group}`)}>
                    {shown.filter((one) => (one.group ?? 'other') === group).map(field)}
                </Card>
            ))}
            {data.hidden.length > 0 && <Quiet>{t('settings.hidden')}</Quiet>}
            {changed.length > 0 && (
                <div className='terrx-save'>
                    <span>{t('settings.changed', { count: changed.length })}</span>
                    <Button isSecondary color='grey' className='terrx-text' onClick={() => setValues({})}>{t('discard')}</Button>
                    <Button disabled={wrong.length > 0} onClick={() => { save.reset(); setReview(true); }}>{t('review')}</Button>
                </div>
            )}
            <Ask open={review} title={t('settings.ask')} go={t('save')} pending={save.isPending} error={save.error} onClose={() => setReview(false)} onGo={() => save.mutate()}>
                <ul className='terrx-list terrx-scroll' dir={dir}>
                    {changed.map((one) => (
                        <li key={one.key}>
                            <span><bdi>{named(one)}</bdi></span>
                            {one.kind !== 'secret' && <span className='terrx-was'><Name>{said(one, one.value)}</Name></span>}
                            <Name>{said(one, values[one.key]!)}</Name>
                        </li>
                    ))}
                </ul>
            </Ask>
            <Ask open={back} title={t('settings.back')} go={t('settings.back')} pending={undo.isPending} error={undo.error} onClose={() => setBack(false)} onGo={() => undo.mutate()}>
                <p>{t('settings.back_about', { time: data.back === null ? '' : exactly(new Date(data.back * 1000).toISOString(), locale) })}</p>
            </Ask>
        </>
    );
}

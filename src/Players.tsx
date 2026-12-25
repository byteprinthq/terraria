import { Alert, Button, Card, Input, Select, Switch, toast, useServerPermission } from '@pterodactyl/sdk';
import { useState } from 'react';
import { useApi, useChange, useRead, type Accounts as AccountsData, type Online, type Overview, type Player, type Players as Data } from './api';
import { useOnline } from './Overview';
import { Ask, Line, Name, Pending, Quiet, Row, Small } from './ui';
import { exactly, listed, useWords } from './words';

export function Players() {
    const players = useServerPermission('ext.terraria.players');
    const accounts = useServerPermission('ext.terraria.accounts');
    const { data } = useRead<Overview>('overview', 'overview', { every: 15_000 });
    return (
        <div className='terrx-stack'>
            {players && <People />}
            {accounts && data?.kind === 'tshock' && <Accounts />}
        </div>
    );
}

const SPANS = [0, 60, 1440, 10080, 43200];

function People() {
    const { t, locale } = useWords();
    const api = useApi();
    const speaks = useServerPermission('control.console');
    const writes = useServerPermission('file.update');
    const query = useRead<Data>('players', 'players');
    const now = useRead<Overview>('overview', 'overview', { every: 15_000 }).data;
    const running = now?.state === 'running';
    const online = useOnline(speaks && running);
    const [target, setTarget] = useState<{ player: Player | null; what: 'kick' | 'ban' } | null>(null);
    const [name, setName] = useState('');
    const [reason, setReason] = useState('');
    const [minutes, setMinutes] = useState(0);
    const [address, setAddress] = useState(false);
    const [text, setText] = useState('');
    const shut = () => { setTarget(null); setReason(''); setName(''); setMinutes(0); setAddress(false); };
    const act = useChange<Online | Data>(null, (api) => {
        const { player, what } = target!;
        const body = { reason: reason || null, minutes: minutes || null };
        return player === null ? api.send<Data>('post', 'bans', { name, ...body }) : api.send<Online>('post', `players/${what}`, { ...player, ...(what === 'ban' ? { ...body, address } : { reason: body.reason }) });
    }, (data) => {
        if ('players' in data) api.client.setQueryData(api.key('online'), data);
        void query.refetch();
        toast.success(t(target!.what === 'kick' ? 'players.kicked' : 'players.banned'));
        shut();
    });
    const pardon = useChange('players', (api, id: string | number) => api.send<Data>('delete', `bans/${id}`), () => toast.success(t('players.pardoned')));
    const say = useChange<unknown>(null, (api) => api.send('post', 'say', { text }), () => { setText(''); toast.success(t('players.said')); });
    const { problem } = useWords();

    const data = query.data;
    if (!data) return <Pending error={query.error} again={() => query.refetch()} />;
    const tshock = data.kind === 'tshock';
    const ask = (player: Player | null, what: 'kick' | 'ban') => { act.reset(); setTarget({ player, what }); };

    return (
        <>
            <Card title={t('players.online')}>
                {!speaks ? (
                    <Quiet>{t('overview.no_console')}</Quiet>
                ) : !running ? (
                    <Quiet>{t('overview.off')}</Quiet>
                ) : !online.data ? (
                    <Pending error={online.error} again={() => online.refetch()} />
                ) : online.data.players.length === 0 ? (
                    <Quiet>{t(online.data.count === null ? 'overview.unknown' : 'overview.nobody')}</Quiet>
                ) : (
                    <>
                        {!online.data.sure && <Quiet>{t('players.unsure')}</Quiet>}
                        <ul className='terrx-rows'>
                            {online.data.players.map((one, n) => (
                                <Row key={`${one.slot ?? n}${one.name}`} tone='good' title={<Name>{one.name}</Name>}>
                                    <Small disabled={!online.data.sure} onClick={() => ask(one, 'kick')}>{t('players.kick')}</Small>
                                    <Small disabled={!online.data.sure} onClick={() => ask(one, 'ban')}>{t('players.ban')}</Small>
                                </Row>
                            ))}
                        </ul>
                    </>
                )}
            </Card>
            {speaks && (
                <Card title={t('players.say')}>
                    <form className='terrx-bar' onSubmit={(event) => { event.preventDefault(); if (text.trim()) say.mutate(); }}>
                        <Input dir='auto' aria-label={t('players.say')} placeholder={t('players.say_hint')} maxLength={200} value={text} onChange={(event) => setText(event.target.value)} />
                        <Button type='submit' disabled={!running || !text.trim()} isLoading={say.isPending}>{t('players.send')}</Button>
                    </form>
                    {!!say.error && <p role='alert' className='terrx-wrong'>{problem(say.error)}</p>}
                </Card>
            )}
            <Card title={t('players.bans')}>
                {!data.readable && <Alert type='warning'>{t('stops.accounts_unreadable')}</Alert>}
                {data.bans.length === 0 ? <Quiet>{t('players.no_bans')}</Quiet> : (
                    <ul className='terrx-rows'>
                        {data.bans.map((one) => (
                            <Row
                                key={one.id}
                                title={one.name ? <Name>{one.name}</Name> : t(`players.by_${one.kind}`, { id: one.id })}
                                about={listed([
                                    ...(one.name && (!tshock || one.kind === 'ip') ? [t('players.address_too')] : []),
                                    ...(one.reason && one.reason !== '-' ? [t('players.because', { reason: one.reason })] : []),
                                    ...(tshock ? [one.until ? t('players.until', { time: exactly(new Date(one.until * 1000).toISOString(), locale) }) : t('players.for_ever')] : []),
                                ], locale)}
                            >
                                {writes && (!tshock || speaks) && <Small disabled={pardon.isPending || (tshock && !running)} onClick={() => pardon.mutate(one.id)}>{t('players.pardon')}</Small>}
                            </Row>
                        ))}
                    </ul>
                )}
                {!!pardon.error && <p role='alert' className='terrx-wrong'>{problem(pardon.error)}</p>}
                {tshock && speaks && <Button isSecondary color='grey' className='terrx-text' disabled={!running} onClick={() => ask(null, 'ban')}>{t('players.ban_name')}</Button>}
                {tshock && !running && <Quiet>{t('players.bans_running')}</Quiet>}
            </Card>
            {data.whitelist && <Whitelist key={data.whitelist.list.join() + data.whitelist.on} on={data.whitelist.on} list={data.whitelist.list} writes={writes} />}

            <Ask open={target !== null} title={target?.player ? t(`players.ask_${target.what}`, { name: target.player.name }) : t('players.ban_name')} go={t(target?.what === 'kick' ? 'players.kick' : 'players.ban')} danger pending={act.isPending} error={act.error} disabled={target?.player === null && !name.trim()} onClose={shut} onGo={() => act.mutate()}>
                {target?.player === null && (
                    <Line id='terrx-ban-name' label={t('players.name')}>
                        <Input id='terrx-ban-name' dir='auto' maxLength={40} value={name} onChange={(event) => setName(event.target.value)} />
                    </Line>
                )}
                {tshock ? (
                    <Line id='terrx-reason' label={t('players.reason')} help={t('players.reason_about')}>
                        <Input id='terrx-reason' dir='auto' maxLength={100} value={reason} onChange={(event) => setReason(event.target.value)} />
                    </Line>
                ) : (
                    <p>{t(target?.what === 'kick' ? 'players.plain_kick' : 'players.plain_ban')}</p>
                )}
                {tshock && target?.what === 'ban' && (
                    <>
                        <Line id='terrx-span' label={t('players.how_long')}>
                            <Select id='terrx-span' value={String(minutes)} onChange={(value) => setMinutes(Number(value))} options={SPANS.map((one) => ({ value: String(one), label: t(`players.span_${one}`) }))} />
                        </Line>
                        {target.player && <Switch checked={address} onChange={setAddress} label={t('players.address')} description={t('players.address_about')} controlPosition='end' />}
                    </>
                )}
            </Ask>
        </>
    );
}

function Whitelist({ on, list, writes }: { on: boolean; list: string[]; writes: boolean }) {
    const { t, problem } = useWords();
    const [active, setActive] = useState(on);
    const [all, setAll] = useState(list);
    const [one, setOne] = useState('');
    const save = useChange('players', (api, _: void) => api.send<Data>('put', 'whitelist', { on: active, list: all }), () => toast.success(t('players.list_saved')));
    return (
        <Card title={t('players.whitelist')}>
            <Switch checked={active} disabled={!writes} onChange={setActive} label={t('players.whitelist_on')} description={t('players.whitelist_about')} controlPosition='end' />
            <ul className='terrx-rows'>
                {all.map((each) => (
                    <Row key={each} title={<bdi dir='ltr'>{each}</bdi>}>
                        {writes && <Small onClick={() => setAll(all.filter((other) => other !== each))}>{t('players.take_out')}</Small>}
                    </Row>
                ))}
            </ul>
            {writes && (
                <form className='terrx-bar' onSubmit={(event) => { event.preventDefault(); if (one.trim()) { setAll([...new Set([...all, one.trim()])]); setOne(''); } }}>
                    <Input dir='ltr' aria-label={t('players.ip')} placeholder={t('players.ip')} maxLength={50} value={one} onChange={(event) => setOne(event.target.value)} />
                    <Button type='submit' isSecondary color='grey' className='terrx-text' disabled={!one.trim()}>{t('players.put_in')}</Button>
                </form>
            )}
            {(active !== on || all.join() !== list.join()) && <Button isLoading={save.isPending} onClick={() => save.mutate()}>{t('save')}</Button>}
            {!!save.error && <p role='alert' className='terrx-wrong'>{problem(save.error)}</p>}
        </Card>
    );
}

type Doing = { what: 'new' | 'password' | 'group' | 'delete' | 'new_group' | 'delete_group'; name: string };

function Accounts() {
    const { t, locale, problem } = useWords();
    const query = useRead<AccountsData>('accounts', 'accounts');
    const [doing, setDoing] = useState<Doing | null>(null);
    const [name, setName] = useState('');
    const [password, setPassword] = useState('');
    const [group, setGroup] = useState('default');
    const [shown, setShown] = useState<string | null>(null);
    const [right, setRight] = useState('');
    const act = useChange('accounts', (api, _: void) => {
        const { what, name: old } = doing!;
        if (what === 'delete') return api.send<AccountsData>('post', 'accounts/delete', { name: old });
        if (what === 'delete_group') return api.send<AccountsData>('post', 'groups/delete', { name: old });
        if (what === 'new_group') return api.send<AccountsData>('post', 'groups', { name, parent: group });
        return api.send<AccountsData>('post', 'accounts', { name: what === 'new' ? name : old, group, password: what === 'group' ? null : password });
    }, () => { setDoing(null); setPassword(''); toast.success(t('accounts.done')); });
    const change = useChange('accounts', (api, value: { group: string; right: string; on: boolean }) => api.send<AccountsData>('put', 'groups/right', value), () => setRight(''));
    const data = query.data;
    if (!data) return <Card title={t('accounts.title')}><Pending error={query.error} again={() => query.refetch()} /></Card>;
    if (!data.found) return <Card title={t('accounts.title')}><Quiet>{t('accounts.none_yet')}</Quiet></Card>;
    const off = data.state === 'offline';
    const begin = (what: Doing['what'], one = '', now = 'default') => { act.reset(); setName(''); setPassword(''); setGroup(now); setDoing({ what, name: one }); };
    const open = data.groups.find((one) => one.name === shown);
    const secret = doing?.what === 'new' || doing?.what === 'password';
    const names = data.groups.map((one) => ({ value: one.name, label: one.name }));

    return (
        <>
            <Card title={t('accounts.title')}>
                <Quiet>{t('accounts.about')}</Quiet>
                {data.accounts.length === 0 ? <Quiet>{t('accounts.nobody')}</Quiet> : (
                    <ul className='terrx-rows terrx-scroll'>
                        {data.accounts.map((one) => (
                            <Row key={one.name} title={<Name>{one.name}</Name>} about={t('accounts.in_group', { group: one.group })}>
                                <Small onClick={() => begin('group', one.name, one.group)}>{t('accounts.group')}</Small>
                                <Small disabled={!off} onClick={() => begin('password', one.name, one.group)}>{t('accounts.password')}</Small>
                                <Small onClick={() => begin('delete', one.name)}>{t('delete')}</Small>
                            </Row>
                        ))}
                    </ul>
                )}
                <Button isSecondary color='grey' className='terrx-text' disabled={!off} onClick={() => begin('new')}>{t('accounts.new')}</Button>
                {!off && <Quiet>{t('accounts.only_off')}</Quiet>}
            </Card>
            <Card title={t('accounts.groups')}>
                <Quiet>{t('accounts.groups_about')}</Quiet>
                <ul className='terrx-rows'>
                    {data.groups.map((one) => (
                        <Row key={one.name} title={<Name>{one.name}</Name>} about={listed([t('accounts.rights', { count: one.rights.length }), ...(one.parent ? [t('accounts.parent', { group: one.parent })] : [])], locale)}>
                            <Small aria-expanded={shown === one.name} onClick={() => { change.reset(); setShown(shown === one.name ? null : one.name); }}>{t('accounts.see')}</Small>
                            <Small onClick={() => begin('delete_group', one.name)}>{t('delete')}</Small>
                        </Row>
                    ))}
                </ul>
                <Button isSecondary color='grey' className='terrx-text' onClick={() => begin('new_group')}>{t('accounts.new_group')}</Button>
            </Card>
            {open && (
                <Card title={t('accounts.rights_of', { group: open.name })}>
                    <form className='terrx-bar' onSubmit={(event) => { event.preventDefault(); if (right.trim()) change.mutate({ group: open.name, right: right.trim(), on: true }); }}>
                        <Input dir='ltr' aria-label={t('accounts.right')} placeholder='tshock.admin.kick' maxLength={100} value={right} onChange={(event) => setRight(event.target.value)} />
                        <Button type='submit' disabled={!right.trim()} isLoading={change.isPending}>{t('players.put_in')}</Button>
                    </form>
                    {!!change.error && <p role='alert' className='terrx-wrong'>{problem(change.error)}</p>}
                    <ul className='terrx-rows terrx-scroll'>
                        {open.rights.map((one) => (
                            <Row key={one} title={<bdi dir='ltr' className='terrx-code'>{one}</bdi>}>
                                <Small disabled={change.isPending} onClick={() => change.mutate({ group: open.name, right: one, on: false })}>{t('players.take_out')}</Small>
                            </Row>
                        ))}
                    </ul>
                </Card>
            )}
            <Ask
                open={doing !== null}
                title={doing ? t(`accounts.ask_${doing.what}`, { name: doing.name }) : ''}
                go={t(doing?.what.startsWith('delete') ? 'delete' : 'save')}
                danger={doing?.what.startsWith('delete')}
                pending={act.isPending}
                error={act.error}
                disabled={(doing?.what.startsWith('new') && !name.trim()) || (secret && password.length < 4)}
                onClose={() => setDoing(null)}
                onGo={() => act.mutate()}
            >
                {doing?.what.startsWith('new') && (
                    <Line id='terrx-new-name' label={t('players.name')}>
                        <Input id='terrx-new-name' dir='auto' autoComplete='off' maxLength={32} value={name} onChange={(event) => setName(event.target.value)} />
                    </Line>
                )}
                {secret && (
                    <Line id='terrx-new-password' label={t('accounts.password')} help={t('accounts.password_about')}>
                        <Input id='terrx-new-password' type='password' autoComplete='new-password' maxLength={72} value={password} onChange={(event) => setPassword(event.target.value)} />
                    </Line>
                )}
                {(doing?.what === 'new' || doing?.what === 'group' || doing?.what === 'new_group') && (
                    <Line id='terrx-new-group' label={t(doing.what === 'new_group' ? 'accounts.takes_from' : 'accounts.group')}>
                        <Select id='terrx-new-group' value={group} onChange={(value) => setGroup(String(value))} options={names} />
                    </Line>
                )}
                {doing?.what.startsWith('delete') && <p>{t(`accounts.${doing.what}_about`)}</p>}
            </Ask>
        </>
    );
}

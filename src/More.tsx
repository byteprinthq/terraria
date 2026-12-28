import { Alert, Button, Card, Input, Select, Switch, toast, useServerPermission } from '@pterodactyl/sdk';
import { useState } from 'react';
import { useApi, useChange, useRead, type Act, type Kind, type Overview, type Planned } from './api';
import { Ask, Line, Pending, Picks, Quiet } from './ui';
import { exactly, useWords } from './words';
import { mark } from './mark';

export function More() {
    const act = useServerPermission('ext.terraria.act');
    const restart = useServerPermission('ext.terraria.restart');
    const speaks = useServerPermission('control.console');
    return (
        <div className='terrx-stack'>
            {act && speaks && <Acts />}
            {restart && speaks && <Plan />}
            {act && speaks && <Count />}
            {!speaks && <NoConsole />}
        </div>
    );
}

function Count() {
    const { t, problem } = useWords();
    const api = useApi();
    const count = useRead<Overview>('overview', 'overview', { every: 15_000 }).data?.count;
    const set = useChange<{ on: boolean }, boolean>(null, (api, on) => api.send('put', 'count', { on }), (next) => {
        const old = api.client.getQueryData<Overview>(api.key('overview'));
        if (old) api.client.setQueryData(api.key('overview'), { ...old, count: next });
        toast.success(t('more.saved'));
    });
    if (!count) return null;
    return (
        <Card title={t('more.count')}>
            <Quiet>{t('more.count_about')}</Quiet>
            <div ref={mark} className='terrx-ask'>
                <Switch checked={count.on} disabled={set.isPending} onChange={(on) => set.mutate(on)} label={t('more.count_on')} />
            </div>
            {!!set.error && <p role='alert' className='terrx-wrong'>{problem(set.error)}</p>}
        </Card>
    );
}

function NoConsole() {
    const { t } = useWords();
    return <Quiet>{t('overview.no_console')}</Quiet>;
}

const GROUPS = ['time', 'weather', 'events', 'care', 'rules'];

function Acts() {
    const { t, problem } = useWords();
    const query = useRead<{ acts: Act[]; state: string; kind: Kind }>('acts', 'acts');
    const now = useRead<Overview>('overview', 'overview', { every: 15_000 }).data;
    const [asks, setAsks] = useState<{ act: Act; value: string | number | null } | null>(null);
    const [values, setValues] = useState<Record<string, string>>({});
    const [answer, setAnswer] = useState<string[]>([]);
    const send = useChange<{ answer: string[] }, { act: string; value: string | number | null }>(null, (api, body) => api.send('post', 'acts', body), (data) => { setAsks(null); setAnswer(data.answer); toast.success(t('more.sent')); });
    const data = query.data;
    if (!data) return <Pending error={query.error} again={() => query.refetch()} />;
    const running = now?.state === 'running';
    const press = (one: Act, value: string | number | null) => { send.reset(); if (one.ask) setAsks({ act: one, value }); else send.mutate({ act: one.id, value }); };
    const button = (one: Act) => {
        const waits = !running || send.isPending;
        if (one.choices) return one.choices.map((value) => <Button key={`${one.id}${value}`} isSecondary color='grey' className='terrx-text' disabled={waits} onClick={() => press(one, value)}>{t(`act.${one.id}_${value}`)}</Button>);
        if (one.min === null) return <Button key={one.id} isSecondary color='grey' className='terrx-text' disabled={waits} onClick={() => press(one, null)}>{t(`act.${one.id}`)}</Button>;
        const value = values[one.id] ?? '';
        const good = /^-?\d+$/.test(value) && Number(value) >= one.min && Number(value) <= one.max!;
        return (
            <form key={one.id} className='terrx-bar terrx-short' onSubmit={(event) => { event.preventDefault(); if (good) press(one, Number(value)); }}>
                <Input type='number' dir='ltr' min={one.min} max={one.max!} aria-label={t(`act.${one.id}`)} placeholder={t('more.between', { name: t(`act.${one.id}`), min: one.min, max: one.max! })} value={value} onChange={(event) => setValues({ ...values, [one.id]: event.target.value })} />
                <Button type='submit' isSecondary color='grey' className='terrx-text' disabled={waits || !good}>{t('more.set')}</Button>
            </form>
        );
    };
    return (
        <>
            {!running && <Alert type='info'>{t('more.off')}</Alert>}
            {!asks && !!send.error && <Alert type='warning'>{problem(send.error)}</Alert>}
            {answer.length > 0 && <Card title={t('more.answer')}><pre dir='ltr' className='terrx-answer'>{answer.join('\n')}</pre></Card>}
            {GROUPS.filter((group) => data.acts.some((one) => one.group === group)).map((group) => (
                <Card key={group} title={t(`more.${group}`)}>
                    <Quiet>{t(`more.${group}_about`)}</Quiet>
                    <div className='terrx-row'>{data.acts.filter((one) => one.group === group && one.min === null).map(button)}</div>
                    {data.acts.filter((one) => one.group === group && one.min !== null).map(button)}
                </Card>
            ))}
            {data.kind !== 'tshock' && <Quiet>{t('more.plain')}</Quiet>}
            {data.kind === 'tshock' && <Quiet>{t('more.bosses')}</Quiet>}
            <Ask open={asks !== null} title={asks ? t(asks.value === null ? `act.${asks.act.id}` : `act.${asks.act.id}_${asks.value}`) : ''} go={t('more.go')} danger={asks?.act.copy} pending={send.isPending} error={send.error} onClose={() => setAsks(null)} onGo={() => send.mutate({ act: asks!.act.id, value: asks!.value })}>
                {asks && <p>{t(`ask.${asks.act.id}`)}</p>}
                {asks?.act.copy && <Quiet>{t('more.copied')}</Quiet>}
            </Ask>
        </>
    );
}

function Plan() {
    const { t, locale, problem } = useWords();
    const api = useApi();
    const power = useServerPermission('control.restart');
    const query = useRead<Overview>('overview', 'overview', { every: 15_000 });
    const [what, setWhat] = useState<'restart' | 'save'>(power ? 'restart' : 'save');
    const [when, setWhen] = useState<'once' | 'daily'>('once');
    const [minutes, setMinutes] = useState(5);
    const [daily, setDaily] = useState('05:00');
    const [message, setMessage] = useState('');
    const put = (plan: Planned) => { const old = api.client.getQueryData<Overview>(api.key('overview')); if (old) api.client.setQueryData(api.key('overview'), { ...old, plan }); };
    const zone = Intl.DateTimeFormat().resolvedOptions().timeZone;
    const plan = useChange<Planned>(null, (api) => api.send('post', 'plan', { what, message: message || null, ...(when === 'daily' ? { daily, zone } : { minutes }) }), (next) => { put(next); toast.success(t('more.planned')); });
    const calm = useChange<Planned>(null, (api) => api.send('delete', 'plan'), (next) => { put(next); toast.success(t('more.called_off')); });
    const data = query.data;
    if (!data) return null;
    const now = data.plan;
    const time = now.at === null ? '' : exactly(new Date(now.at * 1000).toISOString(), locale);
    return (
        <Card title={t('more.plan')}>
            {now.note && <Alert type='warning'>{t(`more.note_${now.note}`)}</Alert>}
            {now.at !== null ? (
                <>
                    <p>{t(now.what === 'save' ? 'more.next_save' : 'more.next_restart', { time })}</p>
                    {now.daily && <Quiet>{t('more.every_day', { time: now.daily, zone: now.zone ?? '' })}</Quiet>}
                    <Button isSecondary color='grey' className='terrx-text' disabled={now.what === 'restart' && !power} isLoading={calm.isPending} onClick={() => calm.mutate()}>{t('more.call_off')}</Button>
                </>
            ) : (
                <div ref={mark} className='terrx-ask'>
                    {power && <Picks label={t('more.what')} value={what} onChange={setWhat} options={[{ value: 'restart', label: t('more.restart') }, { value: 'save', label: t('more.save') }]} />}
                    <Picks label={t('more.when')} value={when} onChange={setWhen} options={[{ value: 'once', label: t('more.once') }, { value: 'daily', label: t('more.daily') }]} />
                    {when === 'once' ? (
                        <Line id='terrx-minutes' label={t('more.in')}>
                            <Select id='terrx-minutes' value={String(minutes)} onChange={(value) => setMinutes(Number(value))} options={[1, 5, 10, 15, 30, 60].map((one) => ({ value: String(one), label: t('more.minutes', { count: one }) }))} />
                        </Line>
                    ) : (
                        <Line id='terrx-daily' label={t('more.at')} help={t('more.zone', { zone })}>
                            <Input id='terrx-daily' type='time' dir='ltr' value={daily} onChange={(event) => setDaily(event.target.value)} />
                        </Line>
                    )}
                    {what === 'restart' && (
                        <Line id='terrx-message' label={t('more.message')} help={t('more.message_about')}>
                            <Input id='terrx-message' dir='auto' maxLength={200} value={message} onChange={(event) => setMessage(event.target.value)} />
                        </Line>
                    )}
                    <Button disabled={when === 'once' && data.state !== 'running' || when === 'daily' && !daily} isLoading={plan.isPending} onClick={() => plan.mutate()}>{t('more.make_plan')}</Button>
                </div>
            )}
            {!!(plan.error ?? calm.error) && <p role='alert' className='terrx-wrong'>{problem(plan.error ?? calm.error)}</p>}
        </Card>
    );
}

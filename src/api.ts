import { http, useCurrentServerRequired } from '@pterodactyl/sdk';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';

export type Kind = 'vanilla' | 'tshock' | 'tmodloader';

export interface World {
    version: number;
    whole: boolean;
    name: string;
    seed: string;
    width: number;
    mode: number;
    clock: string;
    day: boolean;
    evil: string;
    hard: boolean;
    events: string[];
    beaten: string[];
}
export interface Planned {
    at: number | null;
    what: 'restart' | 'save';
    daily: string | null;
    zone: string | null;
    message: string;
    note: 'rights' | 'skipped' | 'failed' | null;
}
export interface Changing {
    id: number;
    was: string | null;
    version: string;
    step: string;
    state: 'running' | 'done' | 'failed' | 'undone' | 'halted';
    why: string | null;
    at: number;
    got: number;
    size: number;
    world: boolean;
}
export interface Problem {
    id: string;
    bad: boolean;
    part: string | null;
    about: Record<string, string>;
}
export interface Overview {
    kind: Kind;
    state: string;
    reads: boolean;
    asks: boolean;
    most: number | null;
    world: World | null;
    file: string | null;
    version: string | null;
    newer: string | null;
    problems: Problem[];
    plan: Planned;
    change: Changing | null;
    /** The answer of the extension Insights, handed on as it came. */
    day: object | null;
    /** Null: without Insights nobody would draw it. */
    count: { on: boolean } | null;
}
export interface Player {
    name: string;
    slot: number | null;
}
export interface Online {
    count: number | null;
    players: Player[];
    sure: boolean;
}
export interface Act {
    id: string;
    group: string;
    choices: string[] | null;
    min: number | null;
    max: number | null;
    ask: boolean;
    copy: boolean;
}

export type Value = string | number | boolean | null;
export interface Field {
    key: string;
    group: string | null;
    kind: 'secret' | 'switch' | 'number' | 'decimal' | 'choice' | 'text' | 'colour';
    value: Value;
    set: boolean | null;
    min: number | null;
    max: number | null;
    choices: string[] | null;
    from: 'file' | 'variable';
    open: boolean;
    why: 'fixed' | 'startup' | null;
    help: string | null;
}
export interface Sheet {
    id: string;
    path: string | null;
    made: boolean;
    readable: boolean;
    sum: string;
    fields: Field[];
    hidden: string[];
    back: number | null;
}

export interface Ban {
    id: string | number;
    kind: string;
    name: string;
    reason: string;
    by: string;
    at: number | null;
    until: number | null;
}
export interface Players {
    kind: Kind;
    state: string;
    bans: Ban[];
    readable: boolean;
    whitelist: { on: boolean; list: string[] } | null;
}
export interface Accounts {
    found: boolean;
    state: string;
    accounts: { name: string; group: string; made: string; last: string }[];
    groups: { name: string; parent: string; rights: string[] }[];
}

export interface WorldEntry {
    file: string;
    size: number;
    changed: string;
    active: boolean;
    looked: boolean;
    about: World | null;
    mods: boolean;
    back: string | null;
}
export interface Copy {
    id: string;
    world: string;
    at: number;
    why: string;
    by: string;
    size: number;
    good: boolean;
    about: World | null;
}
export interface Worlds {
    kind: Kind;
    state: string;
    folder: string;
    worlds: WorldEntry[];
    copies: Copy[];
    next: string | null;
    most: number;
    upload: number;
    /** Why the loaded world cannot be changed: the owner of the panel keeps it, or a right of the panel is missing. */
    why: 'fixed' | 'startup' | null;
    can: { switch: boolean; size: boolean; difficulty: boolean; seed: boolean };
}

export interface Added {
    kind: Kind;
    state: string;
    readable: boolean;
    open: boolean;
    upload: number;
    list: { id: string; title: string; version: string | null; loader: string | null; author: string; missing: string[]; on: boolean; size: number | null; good: boolean }[];
}
export interface Versions {
    kind: Kind;
    state: string;
    now: string | null;
    newest: string | null;
    all: { version: string; title: string; preview: boolean; game: string | null }[] | null;
    open: boolean;
    change: Changing | null;
    back: boolean;
}

/** The word a refusal of ours carries. */
export const stopOf = (error: unknown) => (error as { response?: { data?: { stop?: string } } } | null)?.response?.data?.stop;
export const aboutOf = (error: unknown) => (error as { response?: { data?: { about?: Record<string, string | number> } } } | null)?.response?.data?.about ?? {};

export function useApi() {
    const server = useCurrentServerRequired();
    const uuid = server.attributes.uuid;
    const base = `/api/client/servers/${uuid}/extensions/terraria`;
    const client = useQueryClient();
    const key = (name: string) => ['terraria', uuid, name];
    return {
        uuid,
        key,
        client,
        // Copying a large world on the node takes longer than the panel usually waits.
        get: async <T>(path: string, params?: object) => (await http.get<T>(`${base}/${path}`, { params, timeout: 60_000 })).data,
        send: async <T>(method: 'post' | 'put' | 'delete', path: string, data?: unknown) => (await http.request<T>({ method, url: `${base}/${path}`, data, timeout: 120_000 })).data,
        power: (signal: 'start' | 'stop' | 'restart' | 'kill') => http.post(`/api/client/servers/${uuid}/power`, { signal }),
    };
}

/** A part of the page: asked once, again after a while or on request. */
export function useRead<T>(name: string, path: string, options: { every?: number | false; enabled?: boolean; params?: object } = {}) {
    const api = useApi();
    return useQuery({ queryKey: api.key(name), queryFn: () => api.get<T>(path, options.params), staleTime: 10_000, retry: false, refetchInterval: options.every ?? false, enabled: options.enabled ?? true });
}

/** A change whose answer is the new state of the part. What the overview says may be old after it. */
export function useChange<T, V = void>(name: string | null, run: (api: ReturnType<typeof useApi>, value: V) => Promise<T>, done?: (data: T, value: V) => void) {
    const api = useApi();
    return useMutation({
        mutationFn: (value: V) => run(api, value),
        onSuccess: (data, value) => {
            if (name) api.client.setQueryData(api.key(name), data);
            if (name !== 'overview') void api.client.invalidateQueries({ queryKey: api.key('overview') });
            done?.(data, value);
        },
    });
}

/** Sends a file straight to the node, as the file manager of the panel does. */
export async function upload(api: ReturnType<typeof useApi>, path: string, files: File[], onPercent: (percent: number) => void) {
    const to = await api.send<{ url: string; folder: string }>('post', path);
    const body = new FormData();
    for (const file of files) body.append('files', file, file.name);
    await new Promise<void>((resolve, reject) => {
        const request = new XMLHttpRequest();
        request.upload.onprogress = (event) => event.lengthComputable && onPercent(Math.round((100 * event.loaded) / event.total));
        request.onload = () => (request.status < 300 ? resolve() : reject(new Error('upload')));
        request.onerror = () => reject(new Error('upload'));
        request.open('POST', `${to.url}&directory=${encodeURIComponent(to.folder)}`);
        request.send(body);
    });
}

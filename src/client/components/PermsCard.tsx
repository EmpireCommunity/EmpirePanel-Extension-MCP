import { useEffect, useMemo, useState } from 'react';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { Button, Card, Label, Select, Switch, httpErrorToHuman, toast, useExtensionTranslation } from '@pterodactyl/sdk';
import { GROUPS, LEVELS, keys, savePrefs, type Level, type McpState, type Prefs } from '../api';
import { withSelection } from '../serverSelection';
import ServerPicker from './ServerPicker';

const levelRank = (level: Level) => LEVELS.indexOf(level);

function samePrefs(a: Prefs, b: Prefs): boolean {
    return (
        a.enabled === b.enabled &&
        a.all_servers === b.all_servers &&
        a.level === b.level &&
        JSON.stringify([...a.servers].sort()) === JSON.stringify([...b.servers].sort()) &&
        JSON.stringify([...a.groups].sort()) === JSON.stringify([...b.groups].sort())
    );
}

export default function PermsCard({ state }: { state: McpState }) {
    const { t } = useExtensionTranslation('messages');
    const queryClient = useQueryClient();
    const [draft, setDraft] = useState<Prefs>(state.prefs);

    useEffect(() => setDraft(state.prefs), [state.prefs]);

    const dirty = useMemo(() => !samePrefs(draft, state.prefs), [draft, state.prefs]);
    const showAdmin =
        state.is_root_admin ?? (draft.groups.includes('admin') || (state.tools ?? []).some((tool) => tool.root_only));
    const availableGroups = GROUPS.filter(
        (g) => state.admin.enabled_groups.includes(g) && (g !== 'admin' || showAdmin)
    );
    const maxRank = levelRank(state.admin.max_level);

    const save = useMutation({
        mutationFn: () => savePrefs(draft),
        onSuccess: (saved) => {
            queryClient.setQueryData<McpState>(keys.state, (old) => (old ? { ...old, prefs: saved.prefs, effective: saved.effective } : old));
            toast.success(t('account.perms.saved'));
        },
        onError: (error) => toast.error(httpErrorToHuman(error)),
    });

    const toggleGroup = (group: string, on: boolean) =>
        setDraft((d) => ({
            ...d,
            groups: on ? [...new Set([...d.groups, group])] : d.groups.filter((g) => g !== group),
        }));

    return (
        <Card title={t('account.perms.title')}>
            <div className={'emcp:grid emcp:gap-6'}>
                <Switch
                    checked={draft.enabled}
                    onChange={(enabled) => setDraft((d) => ({ ...d, enabled }))}
                    label={t('account.perms.enabled')}
                    description={t('account.perms.enabled_hint')}
                />

                <div className={'emcp:grid emcp:gap-2'}>
                    <Label>{t('account.perms.servers')}</Label>
                    <ServerPicker
                        servers={state.servers}
                        value={{ all_servers: draft.all_servers, servers: draft.servers }}
                        onChange={(sel) => setDraft((d) => withSelection(d, sel))}
                        labels={{
                            all: t('account.perms.all_servers'),
                            allHint: t('account.perms.all_servers_hint'),
                            owner: t('account.perms.owner'),
                            none: t('account.perms.no_servers'),
                        }}
                    />
                </div>

                <div className={'emcp:grid emcp:gap-2'}>
                    <Label htmlFor={'emcp-level'}>{t('account.perms.level')}</Label>
                    <Select
                        id={'emcp-level'}
                        value={draft.level}
                        onChange={(level) => setDraft((d) => ({ ...d, level: level as Level }))}
                        options={LEVELS.map((level) => ({
                            value: level,
                            label: t(`levels.${level}`),
                            textLabel: t(`levels.${level}`),
                            disabled: levelRank(level) > maxRank,
                        }))}
                    />
                    <p className={'emcp:m-0 emcp:text-sm emcp:text-muted-foreground'}>{t(`levels.${draft.level}_hint`)}</p>
                    {maxRank < LEVELS.length - 1 && (
                        <p className={'emcp:m-0 emcp:text-sm emcp:text-muted-foreground'}>
                            {t('account.perms.level_limited', { level: t(`levels.${state.admin.max_level}`) })}
                        </p>
                    )}
                </div>

                <div className={'emcp:grid emcp:gap-2'}>
                    <Label>{t('account.perms.groups')}</Label>
                    <p className={'emcp:m-0 emcp:text-sm emcp:text-muted-foreground'}>{t('account.perms.groups_hint')}</p>
                    <div className={'emcp:grid emcp:gap-3 emcp:sm:grid-cols-2'}>
                        {availableGroups.map((group) => (
                            <Switch
                                key={group}
                                checked={draft.groups.includes(group)}
                                onChange={(on) => toggleGroup(group, on)}
                                label={t(`groups.${group}`)}
                                description={group === 'admin' ? t('groups_hint.admin') : undefined}
                            />
                        ))}
                    </div>
                </div>

                <div className={'emcp:flex emcp:flex-wrap emcp:items-center emcp:justify-end emcp:gap-3'}>
                    {dirty && (
                        <>
                            <span className={'emcp:text-sm emcp:text-muted-foreground'}>{t('account.perms.unsaved')}</span>
                            <Button.Text onClick={() => setDraft(state.prefs)} disabled={save.isPending}>
                                {t('account.perms.discard')}
                            </Button.Text>
                        </>
                    )}
                    <Button color={'primary'} disabled={!dirty} isLoading={save.isPending} onClick={() => save.mutate()}>
                        {t('account.perms.save')}
                    </Button>
                </div>
            </div>
        </Card>
    );
}

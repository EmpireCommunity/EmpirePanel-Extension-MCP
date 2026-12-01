import { useEffect, useState, type ReactNode } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import {
    Button,
    Card,
    Input,
    Label,
    Select,
    Spinner,
    Alert,
    Switch,
    TextArea,
    httpErrorToHuman,
    toast,
    useExtensionTranslation,
} from '@pterodactyl/sdk';
import { GROUPS, LEVELS, getAdminConfig, keys, saveAdminConfig, type AccessMode, type AdminConfig } from '../api';

function Field({ id, label, hint, children }: { id: string; label: string; hint?: string; children: ReactNode }) {
    return (
        <div className={'emcp:grid emcp:gap-1'}>
            <Label htmlFor={id}>{label}</Label>
            {children}
            {hint && <p className={'emcp:m-0 emcp:text-sm emcp:text-muted-foreground'}>{hint}</p>}
        </div>
    );
}

export default function AdminForm() {
    const { t } = useExtensionTranslation('messages');
    const queryClient = useQueryClient();
    const config = useQuery({ queryKey: keys.adminConfig, queryFn: getAdminConfig });
    const [form, setForm] = useState<AdminConfig | null>(null);

    useEffect(() => {
        if (config.data) setForm(config.data);
    }, [config.data]);

    const save = useMutation({
        mutationFn: (value: AdminConfig) => saveAdminConfig(value),
        onSuccess: (saved) => {
            queryClient.setQueryData(keys.adminConfig, saved);
            toast.success(t('admin.saved'));
        },
        onError: (error) => toast.error(httpErrorToHuman(error)),
    });

    if (config.isLoading) return <Spinner centered />;
    if (config.isError || !form) return <Alert type={'danger'}>{t('admin.load_failed')}</Alert>;

    const set = <K extends keyof AdminConfig>(key: K, value: AdminConfig[K]) => setForm({ ...form, [key]: value });
    const text = (key: keyof AdminConfig & string, hint = true) => (
        <Field id={`emcp-${key}`} label={t(`admin.${section(key)}.${key}`)} hint={hint ? tryHint(key) : undefined}>
            <Input id={`emcp-${key}`} value={String(form[key] ?? '')} onChange={(e) => set(key, e.target.value as never)} />
        </Field>
    );
    const num = (key: keyof AdminConfig & string, min: number, max?: number) => (
        <Field id={`emcp-${key}`} label={t(`admin.${section(key)}.${key}`)} hint={tryHint(key)}>
            <Input
                id={`emcp-${key}`}
                type={'number'}
                min={min}
                max={max}
                value={String(form[key] ?? '')}
                onChange={(e) => set(key, (e.target.value === '' ? min : Number(e.target.value)) as never)}
            />
        </Field>
    );
    const tryHint = (key: string): string | undefined => {
        const k = `admin.${section(key)}.${key}_hint`;
        const value = t(k);
        return value === k ? undefined : value;
    };

    const enabledGroups = form.enabled_groups;
    const toggleGroup = (group: string, on: boolean) => {
        const next = new Set(enabledGroups);
        if (on) next.add(group);
        else next.delete(group);
        set('enabled_groups', GROUPS.filter((g) => next.has(g)));
    };

    const accessOptions: { value: AccessMode; label: string }[] = [
        { value: 'all', label: t('admin.general.access_all') },
        { value: 'listed', label: t('admin.general.access_listed') },
        { value: 'admins', label: t('admin.general.access_admins') },
    ];

    return (
        <form
            className={'emcp:grid emcp:gap-4'}
            onSubmit={(e) => {
                e.preventDefault();
                save.mutate(form);
            }}
        >
            <Card title={t('admin.general.title')}>
                <div className={'emcp:grid emcp:gap-4'}>
                    <Switch
                        checked={form.enabled}
                        onChange={(v) => set('enabled', v)}
                        label={t('admin.general.enabled')}
                        description={t('admin.general.enabled_hint')}
                    />
                    <Field id={'emcp-access_mode'} label={t('admin.general.access_mode')}>
                        <Select
                            id={'emcp-access_mode'}
                            value={form.access_mode}
                            onChange={(v) => set('access_mode', v as AccessMode)}
                            options={accessOptions.map((o) => ({ ...o, textLabel: o.label }))}
                        />
                    </Field>
                    {form.access_mode === 'listed' && (
                        <Field
                            id={'emcp-allowed_users'}
                            label={t('admin.general.allowed_users')}
                            hint={t('admin.general.allowed_users_hint')}
                        >
                            <TextArea
                                id={'emcp-allowed_users'}
                                rows={3}
                                value={form.allowed_users}
                                onChange={(e) => set('allowed_users', e.target.value)}
                            />
                        </Field>
                    )}
                    <Field id={'emcp-max_level'} label={t('admin.general.max_level')}>
                        <Select
                            id={'emcp-max_level'}
                            value={form.max_level}
                            onChange={(v) => set('max_level', v as AdminConfig['max_level'])}
                            options={LEVELS.map((l) => ({ value: l, label: t(`levels.${l}`), textLabel: t(`levels.${l}`) }))}
                        />
                    </Field>
                    <div className={'emcp:grid emcp:gap-2'}>
                        <Label>{t('admin.general.enabled_groups')}</Label>
                        <p className={'emcp:m-0 emcp:text-sm emcp:text-muted-foreground'}>
                            {t('admin.general.enabled_groups_hint')}
                        </p>
                        <div className={'emcp:grid emcp:gap-3 emcp:sm:grid-cols-2'}>
                            {GROUPS.map((g) => (
                                <Switch
                                    key={g}
                                    checked={enabledGroups.includes(g)}
                                    onChange={(on) => toggleGroup(g, on)}
                                    label={t(`groups.${g}`)}
                                    description={g === 'admin' ? t('groups_hint.admin') : undefined}
                                />
                            ))}
                        </div>
                    </div>
                    <Switch
                        checked={form.allow_admin_tools}
                        onChange={(v) => set('allow_admin_tools', v)}
                        label={t('admin.general.allow_admin_tools')}
                        description={t('admin.general.allow_admin_tools_hint')}
                    />
                    {form.allow_admin_tools && <Alert type={'warning'}>{t('admin.general.allow_admin_tools_warning')}</Alert>}
                </div>
            </Card>

            <Card title={t('admin.security.title')}>
                <div className={'emcp:grid emcp:gap-4'}>
                    <Switch
                        checked={form.accept_api_keys}
                        onChange={(v) => set('accept_api_keys', v)}
                        label={t('admin.security.accept_api_keys')}
                        description={t('admin.security.accept_api_keys_hint')}
                    />
                    <Switch
                        checked={form.notify_on_connect}
                        onChange={(v) => set('notify_on_connect', v)}
                        label={t('admin.security.notify_on_connect')}
                        description={t('admin.security.notify_on_connect_hint')}
                    />
                    {num('access_token_ttl', 300, 86400)}
                    {num('refresh_token_ttl_days', 1, 365)}
                    {num('max_connections_per_user', 1, 100)}
                    {num('rate_limit_per_minute', 1)}
                    {num('max_read_kb', 1)}
                    {num('max_write_kb', 1)}
                    <Field
                        id={'emcp-download_domains'}
                        label={t('admin.security.download_domains')}
                        hint={t('admin.security.download_domains_hint')}
                    >
                        <TextArea
                            id={'emcp-download_domains'}
                            rows={4}
                            value={form.download_domains}
                            onChange={(e) => set('download_domains', e.target.value)}
                        />
                    </Field>
                </div>
            </Card>

            <Card title={t('admin.addresses.title')}>
                <div className={'emcp:grid emcp:gap-4'}>
                    {text('sftp_host')}
                    {text('database_host_note')}
                    {text('server_name')}
                    <Field
                        id={'emcp-extra_instructions'}
                        label={t('admin.addresses.extra_instructions')}
                        hint={t('admin.addresses.extra_instructions_hint')}
                    >
                        <TextArea
                            id={'emcp-extra_instructions'}
                            rows={4}
                            value={form.extra_instructions}
                            onChange={(e) => set('extra_instructions', e.target.value)}
                        />
                    </Field>
                </div>
            </Card>

            <Card title={t('admin.advanced.title')}>
                <div className={'emcp:grid emcp:gap-4'}>
                    <p className={'emcp:m-0 emcp:text-sm emcp:text-muted-foreground'}>{t('admin.advanced.intro')}</p>
                    {text('internal_api_url')}
                    {text('internal_api_host')}
                    {num('audit_retention_days', 1)}
                </div>
            </Card>

            <div className={'emcp:flex emcp:justify-end'}>
                <Button type={'submit'} color={'primary'} isLoading={save.isPending}>
                    {t('admin.save')}
                </Button>
            </div>
        </form>
    );
}

const SECTIONS: Record<string, string> = {
    access_token_ttl: 'security',
    refresh_token_ttl_days: 'security',
    max_connections_per_user: 'security',
    rate_limit_per_minute: 'security',
    max_read_kb: 'security',
    max_write_kb: 'security',
    sftp_host: 'addresses',
    database_host_note: 'addresses',
    server_name: 'addresses',
    internal_api_url: 'advanced',
    internal_api_host: 'advanced',
    audit_retention_days: 'advanced',
};

function section(key: string): string {
    return SECTIONS[key] ?? 'general';
}

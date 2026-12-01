import { useState } from 'react';
import { Button, Card, Dialog, Code, Label, useExtensionTranslation, cn } from '@pterodactyl/sdk';
import type { McpState } from '../api';
import { CLIENT_IDS, clientInfo, type ClientId } from '../clients';
import CopyButton from './CopyButton';

const keyOf = (id: ClientId) => id.replace('-', '_');

function Snippet({ text, className }: { text: string; className?: string }) {
    return (
        <pre
            className={cn(
                'emcp:m-0 emcp:overflow-x-auto emcp:rounded-md emcp:bg-sunken emcp:p-3 emcp:text-sm emcp:whitespace-pre-wrap emcp:break-all',
                className
            )}
        >
            <code>{text}</code>
        </pre>
    );
}

export default function ConnectCard({ state }: { state: McpState }) {
    const { t } = useExtensionTranslation('messages');
    const [client, setClient] = useState<ClientId>('claude-code');
    const [advanced, setAdvanced] = useState(false);
    const name = state.admin.server_name;
    const url = state.mcp_url;
    const info = clientInfo(client, name, url);
    const copy = {
        label: t('common.copy'),
        copiedLabel: t('common.copied'),
        failedLabel: t('common.copy_failed'),
    };

    return (
        <Card title={t('account.connect.title')}>
            <div className={'emcp:grid emcp:gap-4'}>
                <p className={'emcp:m-0'}>{t('account.connect.intro')}</p>
                <div>
                    <CopyButton
                        size={'large'}
                        color={'primary'}
                        text={state.prompt}
                        label={t('account.connect.copy_prompt')}
                        copiedLabel={t('account.connect.prompt_copied')}
                        failedLabel={t('common.copy_failed')}
                    />
                </div>

                <hr className={'emcp:border-border'} />
                <p className={'emcp:m-0 emcp:text-sm emcp:text-muted-foreground'}>{t('account.connect.or_manual')}</p>

                <div className={'emcp:flex emcp:flex-wrap emcp:gap-2'} role={'tablist'}>
                    {CLIENT_IDS.map((id) => (
                        <Button
                            key={id}
                            role={'tab'}
                            aria-selected={id === client}
                            size={'small'}
                            isSecondary={id !== client}
                            color={id === client ? 'primary' : 'grey'}
                            onClick={() => setClient(id)}
                        >
                            {t(`account.clients.${keyOf(id)}.name`)}
                        </Button>
                    ))}
                </div>

                <div className={'emcp:grid emcp:gap-3'} role={'tabpanel'}>
                    <p className={'emcp:m-0'}>{t(`account.clients.${keyOf(client)}.help`)}</p>

                    {client === 'claude-desktop' || client === 'other' ? (
                        <>
                            {client === 'other' && (
                                <div className={'emcp:grid emcp:gap-1'}>
                                    <Label>{t('account.connect.server_name')}</Label>
                                    <Snippet text={name} />
                                    <CopyButton {...copy} size={'small'} isSecondary text={name} />
                                </div>
                            )}
                            <div className={'emcp:grid emcp:gap-1'}>
                                <Label>
                                    {client === 'other'
                                        ? t('account.connect.http_url')
                                        : t('account.clients.claude_desktop.url_label')}
                                </Label>
                                <Snippet text={url} />
                                <div>
                                    <CopyButton {...copy} size={'small'} isSecondary text={url} />
                                </div>
                            </div>
                            {client === 'other' && state.admin.accept_api_keys && (
                                <p className={'emcp:m-0 emcp:text-sm emcp:text-muted-foreground'}>
                                    {t('account.connect.api_keys_note')}
                                </p>
                            )}
                        </>
                    ) : (
                        info.snippet && (
                            <div className={'emcp:grid emcp:gap-1'}>
                                {info.file && (
                                    <span className={'emcp:text-sm emcp:text-muted-foreground'}>
                                        {t('account.connect.file_label', { file: info.file })}
                                    </span>
                                )}
                                <Snippet text={info.snippet} />
                                <div>
                                    <CopyButton {...copy} size={'small'} isSecondary text={info.snippet} />
                                </div>
                            </div>
                        )
                    )}

                    {client === 'codex' && (
                        <div className={'emcp:grid emcp:gap-1'}>
                            <Label>{t('account.clients.codex.login_label')}</Label>
                            <Snippet text={`codex mcp login ${name}`} />
                            <div>
                                <CopyButton {...copy} size={'small'} isSecondary text={`codex mcp login ${name}`} />
                            </div>
                        </div>
                    )}
                </div>

                <div>
                    <Button.Text size={'small'} onClick={() => setAdvanced(true)}>
                        {t('account.connect.advanced')}
                    </Button.Text>
                </div>
            </div>

            <Dialog
                open={advanced}
                onClose={() => setAdvanced(false)}
                title={t('account.connect.advanced_title')}
                description={t('account.connect.advanced_intro')}
            >
                <div className={'emcp:grid emcp:gap-4'}>
                    <div className={'emcp:grid emcp:gap-1'}>
                        <Label>{t('account.connect.server_name')}</Label>
                        <Code>{name}</Code>
                        <div>
                            <CopyButton {...copy} size={'small'} isSecondary text={name} />
                        </div>
                    </div>
                    <div className={'emcp:grid emcp:gap-1'}>
                        <Label>{t('account.connect.http_url')}</Label>
                        <Code>{url}</Code>
                        <div>
                            <CopyButton {...copy} size={'small'} isSecondary text={url} />
                        </div>
                    </div>
                    <p className={'emcp:m-0 emcp:text-sm emcp:text-muted-foreground'}>{t('account.connect.transport')}</p>
                </div>
                <Dialog.Footer>
                    <Button.Text onClick={() => setAdvanced(false)}>{t('common.close')}</Button.Text>
                </Dialog.Footer>
            </Dialog>
        </Card>
    );
}

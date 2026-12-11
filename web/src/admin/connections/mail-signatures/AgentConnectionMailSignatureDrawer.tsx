import { FormDialog, FormDrawer, FormErrors } from "@mgamadeus/ddd-admin-ui/form";
import { m, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { type FormSubmitError, notify, toFormSubmitError, useConfirm } from "@mgamadeus/ddd-admin-ui/logic";
import { StatusCallout } from "@mgamadeus/ddd-admin-ui/page";
import { Badge, Button, cn, Label, SegmentedControl, Skeleton, Switch, Textarea } from "@mgamadeus/ddd-admin-ui/primitives";
import { Download, Eye, GitCompare, KeyRound, PenLine, Send, Sparkles, Undo2 } from "lucide-react";
import { useEffect, useId, useState } from "react";
import { buildMailSignatureDocument } from "../../../widgets/_shared/mail-signature/MailSignaturePreview";
import { useAgentConnectionsContext } from "../agent-connections-context";
import type { AgentConnectionSummary } from "../agent-connections-types";
import { ProviderMark } from "../connection-logos";
import {
  type AgentConnectionMailSignatureAddress,
  agentConnectionMailSignatureAddressesOf,
  type AgentConnectionMailSignatureSource,
  type AgentConnectionMailSignatureVersionWire,
} from "./agent-connection-mail-signatures";

export interface AgentConnectionMailSignatureDrawerProps {
  /** The connection whose signatures are open, `null` = closed. */
  connection: AgentConnectionSummary | null;
  onClose: () => void;
  /**
   * Opens the agent's chat with a prefilled request for the signature of `address` (the panel's
   * `onDraftSignatureWithAgent`, bound by the host); the drawer closes. Left out = no "Let the agent design it" button.
   */
  onAskAgentToDesign?: (connectionId: number, address: string) => void;
  /** Asks the provider for the signature permission again (the connection's reconnect); left out = the hint names it only. */
  onGrantSignaturePermission?: () => void;
  /** `inline`: the account page's tab "Signatur" (a card, always open); default `drawer`. */
  variant?: "drawer" | "inline";
}

/** What each origin of a version is called. */
const ORIGIN_LABELS: Readonly<Record<string, string>> = {
  READ_FROM_PROVIDER: m("Loaded from the mailbox", { context: "mail-signature-origin" }),
  DERIVED_FROM_SENT_MAILS: m("From sent mails", { context: "mail-signature-origin" }),
  DESIGNED: m("Designed", { context: "mail-signature-origin" }),
  EDITED_BY_HAND: m("Edited by hand", { context: "mail-signature-origin" }),
  CHANGED_AT_PROVIDER: m("Changed in the mailbox", { context: "mail-signature-origin" }),
  REVERTED: m("Restored", { context: "mail-signature-origin" }),
};

/** One signature in a sandboxed frame on a light or a dark mail program's background (no script, https pictures only). */
const SignatureFrame = ({ html, mode, title }: { html: string; mode: "light" | "dark"; title: string }) => (
  <iframe
    title={title}
    sandbox=""
    referrerPolicy="no-referrer"
    srcDoc={buildMailSignatureDocument(html, mode)}
    className="block h-32 w-full rounded-xl border-0"
    data-signature-mode={mode}
  />
);

/** The signature light, dark and as text. */
const SignaturePreviews = ({ version }: { version: AgentConnectionMailSignatureVersionWire }) => {
  const { t } = useTranslate();
  const html = version.html?.trim() ? version.html : null;
  const text = version.text ?? "";
  return (
    <div className="grid gap-3 sm:grid-cols-2" data-testid="agent-connection-mail-signature-previews">
      {html !== null && (
        <>
          <div className="space-y-1">
            <p className="text-xs font-medium text-muted-foreground">{t("Light", { context: "mail-signature" })}</p>
            <SignatureFrame html={html} mode="light" title={t("Signature preview")} />
          </div>
          <div className="space-y-1">
            <p className="text-xs font-medium text-muted-foreground">{t("Dark", { context: "mail-signature" })}</p>
            <SignatureFrame html={html} mode="dark" title={t("Signature preview")} />
          </div>
        </>
      )}
      <div className="space-y-1 sm:col-span-2">
        <p className="text-xs font-medium text-muted-foreground">{t("Text only", { context: "mail-signature" })}</p>
        <pre className="whitespace-pre-wrap break-words rounded-xl bg-muted px-3 py-2 font-mono text-xs" data-testid="agent-connection-mail-signature-text">{`-- \n${text}`}</pre>
      </div>
    </div>
  );
};

/**
 * "Signature" of a mail connection (since 0.43.0): per send-as address the signature the agent
 * appends — light, dark and as text, its source and version and what it was built from; "Let the agent design it",
 * "Edit", "Load from Gmail", "Test mail"; the source (Gmail: in Gmail and here, the agent follows Gmail; or managed
 * here only); "Append automatically"; the versions newest first with View, Compare and Restore. A Google connection
 * without the signature permission shows the hint to grant it. Reads and writes `connections/{id}/mailSignatures*`.
 */
export const AgentConnectionMailSignatureDrawer = ({ connection, onClose, onAskAgentToDesign, onGrantSignaturePermission, variant = "drawer" }: AgentConnectionMailSignatureDrawerProps) => {
  const { t } = useTranslate();
  const confirm = useConfirm();
  const { api, writesAllowed } = useAgentConnectionsContext();
  const autoAppendId = useId();
  const connectionId = connection?.connectionId ?? 0;
  const useMailSignaturesQuery = api.useAgentConnectionMailSignaturesQuery;
  const query = useMailSignaturesQuery?.({ connectionId }, { skip: connection === null });
  const [setSignature, setState] = api.useSetAgentConnectionMailSignatureMutation?.() ?? [null, { isLoading: false }];
  const [revertSignature, revertState] = api.useRevertAgentConnectionMailSignatureMutation?.() ?? [null, { isLoading: false }];
  const [updateSettings, settingsState] = api.useUpdateAgentConnectionMailSignatureSettingsMutation?.() ?? [null, { isLoading: false }];
  const [loadFromProvider, loadState] = api.useLoadAgentConnectionMailSignatureFromProviderMutation?.() ?? [null, { isLoading: false }];
  const [sendTestMail, testMailState] = api.useSendAgentConnectionMailSignatureTestMailMutation?.() ?? [null, { isLoading: false }];
  const addresses = agentConnectionMailSignatureAddressesOf(query?.data);
  const [chosenAddress, setChosenAddress] = useState<string | null>(null);
  const [viewedVersionNumber, setViewedVersionNumber] = useState<number | null>(null);
  const [comparedVersionNumber, setComparedVersionNumber] = useState<number | null>(null);
  const [editText, setEditText] = useState<string | null>(null);
  const [submitError, setSubmitError] = useState<FormSubmitError | null>(null);

  useEffect(() => {
    setChosenAddress(null);
    setViewedVersionNumber(null);
    setComparedVersionNumber(null);
    setEditText(null);
    setSubmitError(null);
  }, [connectionId]);

  const signature: AgentConnectionMailSignatureAddress | null = addresses.find((entry) => entry.address === chosenAddress) ?? addresses[0] ?? null;
  const viewedVersion = signature?.versions.find((version) => version.versionNumber === viewedVersionNumber) ?? signature?.current ?? null;
  const comparedVersion = signature?.versions.find((version) => version.versionNumber === comparedVersionNumber) ?? null;
  const isBusy = setState.isLoading || revertState.isLoading || settingsState.isLoading || loadState.isLoading || testMailState.isLoading;
  const canWrite = writesAllowed && !isBusy;
  const name = connection?.name ?? connection?.externalAddress ?? "";

  /** Runs one write; its answer refreshes the section through the cache tag. */
  const run = async (write: () => Promise<{ note?: string | null }>, failureMessage: string, successMessage?: string) => {
    setSubmitError(null);
    try {
      const response = await write();
      notify.success(successMessage ?? response.note ?? t("Saved"));
      return true;
    } catch (error) {
      const failure = toFormSubmitError(error, failureMessage);
      setSubmitError(failure);
      notify.submitError(failure);
      return false;
    }
  };

  const handleSourceChange = (source: AgentConnectionMailSignatureSource) => {
    if (signature === null || setSignature === null || signature.current === null || source === signature.source) return;
    void run(
      () =>
        setSignature({
          connectionId,
          address: signature.address,
          source,
          ...(signature.current?.html?.trim() ? { html: signature.current.html } : { text: signature.current?.text ?? "" }),
        }).unwrap(),
      t("The signature could not be saved"),
    );
  };

  const handleRevert = async (version: AgentConnectionMailSignatureVersionWire) => {
    if (signature === null || revertSignature === null || version.versionNumber == null) return;
    const isConfirmed = await confirm({
      title: t("Restore version %versionNumber%?", { replacements: { versionNumber: version.versionNumber } }),
      description: t("It becomes the current signature as a new version; nothing is deleted."),
      confirmLabel: t("Restore", { context: "mail-signature" }),
    });
    if (!isConfirmed) return;
    await run(() => revertSignature({ connectionId, address: signature.address, versionNumber: version.versionNumber ?? 0 }).unwrap(), t("The signature could not be restored"));
  };

  const handleTestMail = async () => {
    if (signature === null || sendTestMail === null) return;
    const isConfirmed = await confirm({
      title: t("Send a test mail?"),
      description: t("A short mail with this signature goes to %address%.", { replacements: { address: signature.address } }),
      confirmLabel: t("Send test mail"),
    });
    if (!isConfirmed) return;
    await run(() => sendTestMail({ connectionId, address: signature.address }).unwrap(), t("The test mail could not be sent"));
  };

  const handleSaveEdit = async () => {
    if (signature === null || setSignature === null || editText === null || editText.trim() === "") return;
    const isSaved = await run(
      () => setSignature({ connectionId, address: signature.address, source: signature.source ?? "MANAGED", text: editText.trim() }).unwrap(),
      t("The signature could not be saved"),
    );
    if (isSaved) setEditText(null);
  };

  const content = (
    <>
      <div className="space-y-5" data-testid="agent-connection-mail-signature-drawer">
        <FormErrors error={submitError} />
        {useMailSignaturesQuery === undefined && <StatusCallout tone="info" title={t("This server keeps no signatures.")} />}
        {query?.isLoading && <Skeleton className="h-40 w-full rounded-2xl" />}
        {query?.isSuccess && addresses.length === 0 && <StatusCallout tone="info" title={t("This mailbox has no send-as address.")} />}
        {addresses.length > 1 && (
          <div className="flex flex-wrap gap-2" role="tablist" aria-label={t("Send as", { context: "mail-signature" })}>
            {addresses.map((entry) => (
              <Button
                key={entry.address}
                type="button"
                role="tab"
                size="sm"
                variant={entry.address === signature?.address ? "default" : "outline"}
                aria-selected={entry.address === signature?.address}
                onClick={() => {
                  setChosenAddress(entry.address);
                  setViewedVersionNumber(null);
                  setComparedVersionNumber(null);
                }}
              >
                {entry.address}
              </Button>
            ))}
          </div>
        )}
        {signature !== null && (
          <>
            {signature.needsProviderSignaturePermission && (
              <StatusCallout
                tone="warning"
                icon={KeyRound}
                title={t("Gmail needs one more permission for signatures")}
                description={t("Until then the signature is kept here only and appended by the agent; Gmail stays unchanged.")}
                actions={
                  onGrantSignaturePermission ? (
                    <Button type="button" size="sm" variant="outline" onClick={onGrantSignaturePermission} disabled={!writesAllowed}>
                      {t("Grant permission")}
                    </Button>
                  ) : undefined
                }
              />
            )}
            {viewedVersion !== null ? (
              <SignaturePreviews version={viewedVersion} />
            ) : (
              <StatusCallout tone="info" title={t("No signature yet")} description={t("Let the agent derive one from your sent mails, or write it by hand.")} />
            )}
            {viewedVersion !== null && (
              <dl className="grid grid-cols-[max-content_1fr] gap-x-4 gap-y-1 text-sm" data-testid="agent-connection-mail-signature-facts">
                <dt className="text-muted-foreground">{t("Source", { context: "mail-signature" })}</dt>
                <dd>{signature.source === "GMAIL" ? t("Gmail", { context: "mail-signature-source" }) : t("Managed by the agent", { context: "mail-signature-source" })}</dd>
                <dt className="text-muted-foreground">{t("Version", { context: "mail-signature" })}</dt>
                <dd>
                  {viewedVersion.versionNumber ?? "–"}
                  {viewedVersion === signature.current ? ` · ${t("current", { context: "mail-signature" })}` : ""}
                </dd>
                <dt className="text-muted-foreground">{t("Built from", { context: "mail-signature" })}</dt>
                <dd>
                  {t(ORIGIN_LABELS[viewedVersion.origin ?? ""] ?? ORIGIN_LABELS.DESIGNED!, { context: "mail-signature-origin" })}
                  {viewedVersion.evidence?.mailsRead
                    ? ` · ${t("%count% of %total% mails", { replacements: { count: viewedVersion.evidence.mailsCarryingIt ?? 0, total: viewedVersion.evidence.mailsRead } })}`
                    : ""}
                </dd>
              </dl>
            )}
            <div className="flex flex-wrap gap-2">
              {onAskAgentToDesign && (
                <Button type="button" size="sm" onClick={() => {
                    onAskAgentToDesign(connectionId, signature.address);
                    onClose();
                  }} disabled={!writesAllowed}>
                  <Sparkles aria-hidden />
                  {t("Let the agent design it")}
                </Button>
              )}
              <Button type="button" size="sm" variant="outline" onClick={() => setEditText(signature.current?.text ?? "")} disabled={!canWrite || setSignature === null}>
                <PenLine aria-hidden />
                {t("Edit", { context: "mail-signature" })}
              </Button>
              {signature.hasProviderSignatures && (
                <Button
                  type="button"
                  size="sm"
                  variant="outline"
                  disabled={!canWrite || loadFromProvider === null}
                  onClick={() => void run(() => loadFromProvider!({ connectionId, address: signature.address }).unwrap(), t("The signature could not be loaded"))}
                >
                  <Download aria-hidden />
                  {t("Load from Gmail")}
                </Button>
              )}
              <Button type="button" size="sm" variant="outline" onClick={() => void handleTestMail()} disabled={!canWrite || sendTestMail === null || signature.current === null || !signature.isAutoAppendEnabled}>
                <Send aria-hidden />
                {t("Test mail")}
              </Button>
            </div>
            {signature.hasProviderSignatures && signature.current !== null && (
              <div className="space-y-2">
                <Label>{t("Source", { context: "mail-signature" })}</Label>
                <SegmentedControl
                  aria-label={t("Source", { context: "mail-signature" })}
                  value={signature.source ?? "MANAGED"}
                  onValueChange={handleSourceChange}
                  options={[
                    { value: "GMAIL", label: t("Gmail", { context: "mail-signature-source" }), translate: false, disabled: !canWrite || !signature.canSetAtProvider },
                    { value: "MANAGED", label: t("Managed by the agent", { context: "mail-signature-source" }), translate: false, disabled: !canWrite },
                  ]}
                  height={36}
                  fullWidth
                />
                <p className="text-xs text-muted-foreground">
                  {signature.source === "GMAIL"
                    ? t("Kept in Gmail under “Send as” and here; a change in Gmail becomes a new version.")
                    : t("Kept here only; Gmail stays unchanged.")}
                </p>
              </div>
            )}
            <div className="flex items-start justify-between gap-4">
              <div className="space-y-0.5">
                <Label htmlFor={autoAppendId}>{t("Append automatically")}</Label>
                <p className="text-xs text-muted-foreground">{t("Once to every mail the agent writes, above a quote.")}</p>
              </div>
              <Switch
                id={autoAppendId}
                checked={signature.isAutoAppendEnabled}
                disabled={!canWrite || updateSettings === null || signature.current === null}
                onCheckedChange={(isChecked) =>
                  void run(() => updateSettings!({ connectionId, address: signature.address, isAutoAppendEnabled: isChecked }).unwrap(), t("The setting could not be saved"))
                }
              />
            </div>
            {signature.versions.length > 0 && (
              <div className="space-y-2" data-testid="agent-connection-mail-signature-versions">
                <p className="text-sm font-medium">{t("Versions", { context: "mail-signature" })}</p>
                <ul className="divide-y rounded-xl border">
                  {signature.versions.map((version) => {
                    const isCurrent = version === signature.current;
                    return (
                      <li key={version.id ?? version.versionNumber} className={cn("flex flex-wrap items-center gap-x-2 gap-y-1 px-3 py-2 text-sm", version === viewedVersion && "bg-muted/60")}>
                        <span className="font-medium">{t("Version %versionNumber%", { replacements: { versionNumber: version.versionNumber ?? 0 } })}</span>
                        {isCurrent && <Badge variant="success">{t("current", { context: "mail-signature" })}</Badge>}
                        <span className="text-muted-foreground">{t(ORIGIN_LABELS[version.origin ?? ""] ?? ORIGIN_LABELS.DESIGNED!, { context: "mail-signature-origin" })}</span>
                        <span className="ml-auto flex flex-wrap gap-1">
                          <Button type="button" size="sm" variant="ghost" onClick={() => setViewedVersionNumber(version.versionNumber ?? null)}>
                            <Eye aria-hidden />
                            {t("View", { context: "mail-signature" })}
                          </Button>
                          {!isCurrent && (
                            <Button
                              type="button"
                              size="sm"
                              variant="ghost"
                              onClick={() => setComparedVersionNumber(comparedVersionNumber === version.versionNumber ? null : (version.versionNumber ?? null))}
                            >
                              <GitCompare aria-hidden />
                              {t("Compare", { context: "mail-signature" })}
                            </Button>
                          )}
                          {!isCurrent && (
                            <Button type="button" size="sm" variant="ghost" onClick={() => void handleRevert(version)} disabled={!canWrite || revertSignature === null}>
                              <Undo2 aria-hidden />
                              {t("Restore", { context: "mail-signature" })}
                            </Button>
                          )}
                        </span>
                      </li>
                    );
                  })}
                </ul>
              </div>
            )}
            {comparedVersion !== null && signature.current !== null && (
              <div className="grid gap-3 sm:grid-cols-2" data-testid="agent-connection-mail-signature-compare">
                <div className="space-y-1">
                  <p className="text-xs font-medium text-muted-foreground">{t("Version %versionNumber%", { replacements: { versionNumber: comparedVersion.versionNumber ?? 0 } })}</p>
                  <pre className="whitespace-pre-wrap break-words rounded-xl bg-muted px-3 py-2 font-mono text-xs">{comparedVersion.text ?? ""}</pre>
                </div>
                <div className="space-y-1">
                  <p className="text-xs font-medium text-muted-foreground">{t("current", { context: "mail-signature" })}</p>
                  <pre className="whitespace-pre-wrap break-words rounded-xl bg-muted px-3 py-2 font-mono text-xs">{signature.current.text ?? ""}</pre>
                </div>
              </div>
            )}
          </>
        )}
      </div>
      <FormDialog
        open={editText !== null}
        onOpenChange={(open) => {
          if (!open) setEditText(null);
        }}
        title={t("Edit the signature")}
        description={t("Plain text, one line per line. Saved as a new version.")}
        submitLabel={t("Save")}
        pendingLabel={t("Saving…")}
        isPending={setState.isLoading}
        isDirty={editText !== null && editText.trim() !== (signature?.current?.text ?? "").trim()}
        submitDisabled={editText === null || editText.trim() === ""}
        onSubmit={(event) => {
          event.preventDefault();
          void handleSaveEdit();
        }}
      >
        <Textarea value={editText ?? ""} onChange={(event) => setEditText(event.target.value)} rows={6} aria-label={t("Signature", { context: "mail-signature" })} />
      </FormDialog>
    </>
  );
  if (variant === "inline") return <div className="rounded-2xl border bg-card p-4 shadow-xs sm:p-5" data-testid="agent-connection-signature-tab">{content}</div>;
  return (
    <FormDrawer
      open={connection !== null}
      onClose={onClose}
      title={
        <span className="flex items-center gap-3">
          <ProviderMark provider={connection?.provider} size="sm" />
          <span className="min-w-0">
            <span className="block">{t("Signature", { context: "mail-signature" })}</span>
            <span className="block truncate text-sm font-normal text-muted-foreground">{[name, connection?.externalAddress].filter(Boolean).join(" · ")}</span>
          </span>
        </span>
      }
    >
      {content}
    </FormDrawer>
  );
};

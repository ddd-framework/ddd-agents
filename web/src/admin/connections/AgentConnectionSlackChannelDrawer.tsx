import { FormActions, FormDrawer, FormErrors } from "@mgamadeus/ddd-admin-ui/form";
import { useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { type FormSubmitError, notify, toFormSubmitError, useConfirm } from "@mgamadeus/ddd-admin-ui/logic";
import { Button, cn, Input, Label, SegmentedControl, Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@mgamadeus/ddd-admin-ui/primitives";
import { Check, Copy, Lock, Search, Trash2 } from "lucide-react";
import { type ReactNode, useEffect, useId, useMemo, useState } from "react";
import { wireElementsOf } from "../wire/admin-wire";
import {
  AGENT_CONNECTION_ADDRESS_AUDIENCE_LABEL,
  AGENT_CONNECTION_ADDRESS_AUDIENCES,
  AGENT_CONNECTION_ADDRESS_BEHAVIOUR_TEXT,
  AGENT_CONNECTION_ADDRESS_BEHAVIOURS,
  AGENT_CONNECTION_ADDRESS_POSTING_TEXT,
  AGENT_CONNECTION_ADDRESS_POSTING_USES,
  agentConnectionPostingUseFor,
  agentConnectionSlackChannelLabel,
  agentConnectionSlackInviteCommand,
  filterAgentConnectionSlackChannels,
  isAgentConnectionAddressBehaviour,
  isAgentConnectionAddressPostingUse,
  isAgentConnectionPostingAllowed,
  isAgentConnectionSlackChannelPickable,
} from "./agent-connection-slack";
import { useAgentConnectionsContext } from "./agent-connections-context";
import type {
  AgentConnectionAddress,
  AgentConnectionAddressAudience,
  AgentConnectionAddressBehaviour,
  AgentConnectionAddressChoicesResponse,
  AgentConnectionAddressPostingUse,
  AgentConnectionIdArg,
  AgentConnectionSlackChannel,
  AgentConnectionSummary,
} from "./agent-connections-types";

/** The value of "no choice" in a select (an empty value is not allowed there). */
const NO_CHOICE = "__none__";

/** Stands in for the choices query of an api object without it: no host choices, only "none". */
const NO_CHOICES_QUERY = (_arg: AgentConnectionIdArg, _options?: { skip?: boolean }): { currentData: AgentConnectionAddressChoicesResponse | undefined } => ({ currentData: undefined });

/** Stands in for the remove mutation of an api object without it: no "Remove release". */
const NO_REMOVE_MUTATION = () => [undefined, { isLoading: false }] as const;

/** Copies a text to the clipboard; false where the browser refuses. */
export const copyAgentConnectionText = async (text: string): Promise<boolean> => {
  try {
    await navigator.clipboard.writeText(text);
    return true;
  } catch {
    return false;
  }
};

/** `/invite @<bot>` with a copy button: what to type in Slack before a channel can be released. */
export const AgentConnectionSlackInviteHint = ({ botName, className }: { botName: string; className?: string }) => {
  const { t } = useTranslate();
  const command = agentConnectionSlackInviteCommand(botName);
  const [copied, setCopied] = useState(false);
  return (
    <span className={cn("inline-flex flex-wrap items-center gap-1.5", className)}>
      <span>{t("in Slack", { context: "agent-connection-slack" })}</span>
      <code className="rounded bg-muted px-1.5 py-0.5 font-mono text-xs text-foreground">{command}</code>
      <Button
        type="button"
        variant="ghost"
        size="icon-sm"
        className="size-6"
        aria-label={t("Copy %command%", { replacements: { command } })}
        onClick={() => {
          void copyAgentConnectionText(command).then((done) => {
            setCopied(done);
            if (!done) notify.error(t("Copying did not work. Select the command and copy it yourself."));
          });
        }}
      >
        {copied ? <Check className="size-3.5" /> : <Copy className="size-3.5" />}
      </Button>
    </span>
  );
};

interface ChoiceCardProps {
  checked: boolean;
  disabled?: boolean;
  label: string;
  hint: string;
  onSelect: () => void;
}

/** One card of a card choice (`role="radio"`): the name and one line of what it means. */
const ChoiceCard = ({ checked, disabled = false, label, hint, onSelect }: ChoiceCardProps) => (
  <button
    type="button"
    role="radio"
    aria-checked={checked}
    disabled={disabled}
    onClick={onSelect}
    className={cn(
      "flex min-w-0 flex-col items-start gap-1 rounded-xl border p-3 text-left transition-colors",
      checked ? "border-primary bg-primary/5 ring-1 ring-primary" : "hover:bg-muted/50",
      disabled && "cursor-not-allowed opacity-50",
    )}
  >
    <span className="text-sm font-semibold">{label}</span>
    <span className="text-xs text-muted-foreground">{hint}</span>
  </button>
);

const FieldBlock = ({ label, hint, children, labelId }: { label: string; hint?: ReactNode; children: ReactNode; labelId: string }) => (
  <div className="space-y-2" role="group" aria-labelledby={labelId}>
    <Label id={labelId}>{label}</Label>
    {children}
    {hint !== undefined && <p className="text-xs text-muted-foreground">{hint}</p>}
  </div>
);

/** A static picture of a report post, under a channel that gets reports. */
const ReportPreview = ({ botName }: { botName: string }) => {
  const { t } = useTranslate();
  return (
    <figure className="space-y-2 rounded-xl border bg-muted/30 p-3" data-testid="agent-connection-slack-report-preview">
      <figcaption className="text-xs font-medium text-muted-foreground">{t("Preview of a report", { context: "agent-connection-slack" })}</figcaption>
      <div className="flex gap-2.5">
        <span aria-hidden className="mt-0.5 size-8 shrink-0 rounded-md bg-primary/15" />
        <div className="min-w-0 space-y-1 text-sm">
          <p>
            <span className="font-semibold">{botName}</span> <span className="rounded bg-muted px-1 text-[10px] font-semibold text-muted-foreground uppercase">{t("App")}</span>
          </p>
          <p className="font-semibold">{t("Daily summary", { context: "agent-connection-slack" })}</p>
          <p className="text-muted-foreground">{t("3 runs finished, 1 needs a look. Details are in the thread.", { context: "agent-connection-slack" })}</p>
        </div>
      </div>
    </figure>
  );
};

export interface AgentConnectionSlackChannelDrawerProps {
  /** The Slack connection; `null` = closed. */
  connection: AgentConnectionSummary | null;
  /** The channels of the workspace read (`GET connections/{id}/slack/channels`). */
  channels: readonly AgentConnectionSlackChannel[];
  /** The bot's name in the workspace (`/invite @…`). */
  botName: string;
  /** The release being edited; `null` = a new release (pick a channel first). */
  address: AgentConnectionAddress | null;
  /** A channel to start a new release with (the "Release" of a row). */
  initialChannelId?: string | null;
  onClose: () => void;
}

/**
 * Releases a channel of the bot's workspace or changes a release (`POST connections/{id}/addresses`). A new release
 * starts with the channel: search over the workspace's channels; only a channel the bot is in can be picked, a released
 * one is greyed out, one without the bot says how to invite it. Then the form: what the agent does there (three
 * cards), what it posts on its own (four cards, only with "Answers and posts", else nothing), whose messages it answers,
 * the account right a linked admin needs there (the host's choices; none = every linked admin) and how new
 * conversations start (the host's purposes; none = the admin's own chat). Editing adds a preview of a report and
 * "Remove release" (`POST connections/{id}/addresses/remove`).
 */
export const AgentConnectionSlackChannelDrawer = ({ connection, channels, botName, address, initialChannelId = null, onClose }: AgentConnectionSlackChannelDrawerProps) => {
  const { t } = useTranslate();
  const confirm = useConfirm();
  const { api, writesAllowed } = useAgentConnectionsContext();
  const idPrefix = useId();
  const connectionId = connection?.connectionId;
  const isEditing = address !== null;
  const useChoices = api.useAgentConnectionAddressChoicesQuery ?? NO_CHOICES_QUERY;
  const { currentData: choices } = useChoices({ connectionId: connectionId ?? 0 }, { skip: connectionId === undefined });
  const rightChoices = useMemo(() => wireElementsOf(choices?.rightChoices), [choices]);
  const purposeChoices = useMemo(() => wireElementsOf(choices?.purposeChoices), [choices]);
  const [upsertAddress, upsertState] = api.useUpsertAgentConnectionAddressMutation();
  const [removeAddress, removeState] = (api.useRemoveAgentConnectionAddressMutation ?? NO_REMOVE_MUTATION)();

  const [channelId, setChannelId] = useState<string | null>(null);
  const [searchTerm, setSearchTerm] = useState("");
  const [behaviour, setBehaviour] = useState<AgentConnectionAddressBehaviour>("ANSWER_MENTIONS");
  const [postingUse, setPostingUse] = useState<AgentConnectionAddressPostingUse>("NONE");
  const [audience, setAudience] = useState<AgentConnectionAddressAudience>("INTERNAL");
  const [requiredAccountRight, setRequiredAccountRight] = useState("");
  const [purposeName, setPurposeName] = useState("");
  const [submitError, setSubmitError] = useState<FormSubmitError | null>(null);

  // a new opening starts from the release (or the form's defaults)
  const openKey = connection === null ? null : `${connectionId}:${address?.externalAddress ?? ""}:${initialChannelId ?? ""}`;
  useEffect(() => {
    if (openKey === null) return;
    setChannelId(address?.externalAddress ?? initialChannelId);
    setSearchTerm("");
    setBehaviour(isAgentConnectionAddressBehaviour(address?.behaviour) ? address.behaviour : "ANSWER_MENTIONS");
    setPostingUse(isAgentConnectionAddressPostingUse(address?.postingUse) ? address.postingUse : "NONE");
    setAudience(address?.audience === "EXTERNAL" ? "EXTERNAL" : "INTERNAL");
    setRequiredAccountRight(address?.requiredAccountRight ?? "");
    setPurposeName(address?.purposeName ?? "");
    setSubmitError(null);
    // the opening decides; the address object of a later render is the same release
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [openKey]);

  const channel = channels.find((candidate) => candidate.channelId === channelId) ?? null;
  const channelName = channel?.name ?? address?.displayName ?? channelId ?? "";
  const shownChannels = useMemo(() => filterAgentConnectionSlackChannels(channels, searchTerm).filter((candidate) => candidate.isArchived !== true), [channels, searchTerm]);
  const postingAllowed = isAgentConnectionPostingAllowed(behaviour);
  const savedPostingUse = agentConnectionPostingUseFor(behaviour, postingUse);
  const isPending = upsertState.isLoading || removeState.isLoading;
  const rightIsKnown = requiredAccountRight === "" || rightChoices.some((choice) => choice.value === requiredAccountRight);
  const purposeIsKnown = purposeName === "" || purposeChoices.some((choice) => choice.value === purposeName);

  const handleSubmit = async () => {
    if (!writesAllowed || connectionId === undefined || channelId === null) return;
    setSubmitError(null);
    try {
      await upsertAddress({
        connectionId,
        externalAddress: channelId,
        displayName: agentConnectionSlackChannelLabel(channelName),
        behaviour,
        postingUse: savedPostingUse,
        audience,
        requiredAccountRight: requiredAccountRight === "" ? null : requiredAccountRight,
        purposeName: purposeName === "" ? null : purposeName,
      }).unwrap();
      notify.success(isEditing ? t("Channel saved", { context: "agent-connection-slack" }) : t("Channel released", { context: "agent-connection-slack" }));
      onClose();
    } catch (error) {
      setSubmitError(toFormSubmitError(error, t("The channel could not be saved")));
    }
  };

  const handleRemove = async () => {
    if (!writesAllowed || connectionId === undefined || address === null || removeAddress === undefined) return;
    const label = agentConnectionSlackChannelLabel(channelName);
    const confirmed = await confirm({
      title: t("Remove the release of %channel%?", { replacements: { channel: label } }),
      description: t("%botName% no longer answers or posts in %channel%. The channel itself stays in Slack.", { replacements: { botName, channel: label } }),
      confirmLabel: t("Remove release", { context: "agent-connection-slack" }),
      confirmVariant: "destructive",
    });
    if (!confirmed) return;
    try {
      await removeAddress({ connectionId, externalAddress: String(address.externalAddress ?? "") }).unwrap();
      notify.success(t("Release removed", { context: "agent-connection-slack" }));
      onClose();
    } catch (error) {
      notify.submitError(toFormSubmitError(error, t("The release could not be removed")));
    }
  };

  const channelPicker = (
    <div className="space-y-2">
      <div className="relative">
        <Search aria-hidden className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
        <Input className="pl-8" value={searchTerm} onChange={(event) => setSearchTerm(event.target.value)} placeholder={t("Search channels…")} aria-label={t("Search channels")} />
      </div>
      <ul className="max-h-72 divide-y overflow-y-auto rounded-xl border" role="radiogroup" aria-label={t("Channel", { context: "agent-connection-slack" })}>
        {shownChannels.length === 0 && <li className="p-3 text-sm text-muted-foreground">{t("No channel matches.")}</li>}
        {shownChannels.map((candidate) => {
          const isReleased = (candidate.addressId ?? null) !== null;
          const isPickable = isAgentConnectionSlackChannelPickable(candidate);
          const isChosen = candidate.channelId === channelId;
          return (
            <li key={candidate.channelId} className={cn("p-2.5", !isPickable && "text-muted-foreground")} data-channel-id={candidate.channelId}>
              <button
                type="button"
                role="radio"
                aria-checked={isChosen}
                disabled={!isPickable}
                onClick={() => setChannelId(candidate.channelId)}
                className={cn("flex w-full items-center gap-2 rounded-md px-1 text-left text-sm", isChosen && "font-semibold text-primary", !isPickable && "cursor-not-allowed")}
              >
                <span className="min-w-0 flex-1 truncate">{agentConnectionSlackChannelLabel(candidate.name)}</span>
                {candidate.isPrivate === true && <Lock aria-label={t("Private channel")} className="size-3.5 shrink-0" />}
                {isReleased && <span className="text-xs">{t("Already released", { context: "agent-connection-slack" })}</span>}
                {isChosen && <Check aria-hidden className="size-4 shrink-0" />}
              </button>
              {!isReleased && candidate.botIsMember !== true && (
                <p className="mt-1 px-1 text-xs">
                  {t("%botName% is missing", { replacements: { botName } })} · <AgentConnectionSlackInviteHint botName={botName} />
                </p>
              )}
            </li>
          );
        })}
      </ul>
    </div>
  );

  return (
    <FormDrawer
      open={connection !== null}
      onClose={onClose}
      title={isEditing ? agentConnectionSlackChannelLabel(channelName) : t("Release a channel", { context: "agent-connection-slack" })}
      description={isEditing ? t("What %botName% does in this channel.", { replacements: { botName } }) : t("Only channels %botName% is in can be released.", { replacements: { botName } })}
      headerActions={
        isEditing && removeAddress !== undefined ? (
          <Button type="button" variant="outline" size="sm" onClick={() => void handleRemove()} disabled={!writesAllowed || isPending}>
            <Trash2 aria-hidden />
            {t("Remove release", { context: "agent-connection-slack" })}
          </Button>
        ) : undefined
      }
    >
      <form
        className="space-y-5"
        onSubmit={(event) => {
          event.preventDefault();
          event.stopPropagation();
          void handleSubmit();
        }}
      >
        <FormErrors error={submitError} />
        {!isEditing && (
          <FieldBlock label={t("Channel", { context: "agent-connection-slack" })} labelId={`${idPrefix}-channel`}>
            {channelPicker}
          </FieldBlock>
        )}
        <FieldBlock label={t("What %botName% does here", { replacements: { botName } })} labelId={`${idPrefix}-behaviour`}>
          <div role="radiogroup" aria-labelledby={`${idPrefix}-behaviour`} className="grid gap-2 sm:grid-cols-3">
            {AGENT_CONNECTION_ADDRESS_BEHAVIOURS.map((candidate) => (
              <ChoiceCard
                key={candidate}
                checked={behaviour === candidate}
                label={t(AGENT_CONNECTION_ADDRESS_BEHAVIOUR_TEXT[candidate].label, { context: "agent-connection-slack" })}
                hint={t(AGENT_CONNECTION_ADDRESS_BEHAVIOUR_TEXT[candidate].hint, { context: "agent-connection-slack", replacements: { botName } })}
                onSelect={() => setBehaviour(candidate)}
              />
            ))}
          </div>
        </FieldBlock>
        <FieldBlock
          label={t("Posts on its own", { context: "agent-connection-slack" })}
          labelId={`${idPrefix}-posting`}
          hint={postingAllowed ? undefined : t("Only with “Answers and posts”.", { context: "agent-connection-slack" })}
        >
          <div role="radiogroup" aria-labelledby={`${idPrefix}-posting`} className="grid gap-2 sm:grid-cols-2">
            {AGENT_CONNECTION_ADDRESS_POSTING_USES.map((candidate) => (
              <ChoiceCard
                key={candidate}
                checked={savedPostingUse === candidate}
                disabled={!postingAllowed}
                label={t(AGENT_CONNECTION_ADDRESS_POSTING_TEXT[candidate].label, { context: "agent-connection-slack" })}
                hint={t(AGENT_CONNECTION_ADDRESS_POSTING_TEXT[candidate].hint, { context: "agent-connection-slack" })}
                onSelect={() => setPostingUse(candidate)}
              />
            ))}
          </div>
        </FieldBlock>
        {isEditing && savedPostingUse === "REPORTS" && <ReportPreview botName={botName} />}
        <FieldBlock label={t("Answers", { context: "agent-connection-slack" })} labelId={`${idPrefix}-audience`}>
          <SegmentedControl
            aria-label={t("Answers", { context: "agent-connection-slack" })}
            translate={false}
            value={audience}
            onValueChange={setAudience}
            options={AGENT_CONNECTION_ADDRESS_AUDIENCES.map((candidate) => ({ value: candidate, label: t(AGENT_CONNECTION_ADDRESS_AUDIENCE_LABEL[candidate], { context: "agent-connection-slack" }) }))}
          />
        </FieldBlock>
        <FieldBlock
          label={t("Answers only admins with the right", { context: "agent-connection-slack" })}
          labelId={`${idPrefix}-right`}
          hint={t("Empty: every admin whose Slack account is linked.", { context: "agent-connection-slack" })}
        >
          <Select value={requiredAccountRight === "" ? NO_CHOICE : requiredAccountRight} onValueChange={(value) => setRequiredAccountRight(value === NO_CHOICE ? "" : value)}>
            <SelectTrigger className="w-full" aria-labelledby={`${idPrefix}-right`}>
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value={NO_CHOICE}>{t("Every linked admin", { context: "agent-connection-slack" })}</SelectItem>
              {rightChoices.map((choice) => (
                <SelectItem key={choice.value} value={choice.value}>
                  {choice.label}
                </SelectItem>
              ))}
              {!rightIsKnown && <SelectItem value={requiredAccountRight}>{requiredAccountRight}</SelectItem>}
            </SelectContent>
          </Select>
        </FieldBlock>
        <FieldBlock
          label={t("New conversations from this channel start as", { context: "agent-connection-slack" })}
          labelId={`${idPrefix}-purpose`}
          hint={t("Empty: in the admin’s own chat.", { context: "agent-connection-slack" })}
        >
          <Select value={purposeName === "" ? NO_CHOICE : purposeName} onValueChange={(value) => setPurposeName(value === NO_CHOICE ? "" : value)}>
            <SelectTrigger className="w-full" aria-labelledby={`${idPrefix}-purpose`}>
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value={NO_CHOICE}>{t("The admin’s own chat", { context: "agent-connection-slack" })}</SelectItem>
              {purposeChoices.map((choice) => (
                <SelectItem key={choice.value} value={choice.value}>
                  {choice.label}
                </SelectItem>
              ))}
              {!purposeIsKnown && <SelectItem value={purposeName}>{purposeName}</SelectItem>}
            </SelectContent>
          </Select>
        </FieldBlock>
        <FormActions
          isDirty={!isEditing || channelId !== null}
          secondary={
            <Button type="button" variant="outline" onClick={onClose} disabled={isPending}>
              {t("Cancel")}
            </Button>
          }
          primary={
            <Button type="submit" disabled={!writesAllowed || channelId === null || isPending} data-testid="agent-connection-slack-channel-save">
              {isPending ? t("Saving…") : isEditing ? t("Save") : t("Release channel", { context: "agent-connection-slack" })}
            </Button>
          }
        />
      </form>
    </FormDrawer>
  );
};

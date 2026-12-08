import { FormActions, FormDrawer, FormErrors } from "@mgamadeus/ddd-admin-ui/form";
import { useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { type FormSubmitError, notify, toFormSubmitError, useConfirm } from "@mgamadeus/ddd-admin-ui/logic";
import { StatusCallout } from "@mgamadeus/ddd-admin-ui/page";
import { Button, cn, Input, Label, SegmentedControl, Select, SelectContent, SelectItem, SelectTrigger, SelectValue, Switch } from "@mgamadeus/ddd-admin-ui/primitives";
import { Check, Copy, Lock, Reply, Search, Trash2 } from "lucide-react";
import { type ReactNode, useEffect, useId, useMemo, useState } from "react";
import { wireElementsOf } from "../wire/admin-wire";
import {
  AGENT_CONNECTION_ADDRESS_AUDIENCE_LABEL,
  AGENT_CONNECTION_ADDRESS_AUDIENCES,
  AGENT_CONNECTION_ADDRESS_BEHAVIOUR_TEXT,
  AGENT_CONNECTION_ADDRESS_BEHAVIOURS,
  AGENT_CONNECTION_ADDRESS_POSTING_TEXT,
  AGENT_CONNECTION_ADDRESS_POSTING_USES,
  AGENT_CONNECTION_DEFAULT_WATCH_COOLDOWN_MINUTES,
  AGENT_CONNECTION_WATCH_COOLDOWN_CHOICES,
  agentConnectionAddressSettingsProblemOf,
  agentConnectionEffectiveBehaviourOf,
  agentConnectionSlackChannelLabel,
  agentConnectionSlackInviteCommand,
  agentConnectionWatchCooldownOf,
  filterAgentConnectionSlackChannels,
  isAgentConnectionAddressPostingUse,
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

/** The value of the cooldown choice that keeps a stored cooldown the form does not offer. */
const cooldownValueOf = (minutes: number): string => String(minutes);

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

/** The form's values as one comparable string: a release is changed once it differs from its opening. */
const formValuesKeyOf = (values: {
  behaviour: AgentConnectionAddressBehaviour;
  watchCooldownMinutes: number;
  answersWithoutMention: boolean;
  agentSpaceId: number | null;
  postingUse: AgentConnectionAddressPostingUse;
  audience: AgentConnectionAddressAudience;
  requiredAccountRight: string;
  purposeName: string;
}): string => JSON.stringify(values);

/** A switch with its title and one line under it. */
const ToggleRow = ({ id, checked, onCheckedChange, disabled, title, hint }: { id: string; checked: boolean; onCheckedChange: (checked: boolean) => void; disabled?: boolean; title: string; hint: string }) => (
  <div className="flex items-start gap-3">
    <Switch id={id} checked={checked} onCheckedChange={onCheckedChange} disabled={disabled} className="mt-0.5" />
    <label htmlFor={id} className="flex min-w-0 flex-col gap-0.5">
      <span className="text-sm font-semibold">{title}</span>
      <span className="text-xs text-muted-foreground">{hint}</span>
    </label>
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
 * Releases a channel of the bot's workspace or changes a release (`POST connections/{id}/addresses`, RB AV-17 / AV-18). A
 * new release starts with the channel: search over the workspace's channels; only a channel the bot is in can be
 * picked, a released one is greyed out, one without the bot says how to invite it. Then the form: what the agent does
 * there (three cards: only when asked, reads along once addressed, always reads along), the cooldown of "reads along
 * once addressed", whether it speaks up without a mention, that threads are conversations of their own, what it posts on
 * its own (four cards, independent of the behaviour), who reads along (only the team or external people too: no
 * "always" and no space then), the account right a linked admin needs there (the host's choices; none = every linked
 * admin), the space the channel's conversations belong to (the shared space or none, only with the team alone, with a
 * warning what everyone in the channel then sees) and how new conversations start (the host's purposes; none = the
 * admin's own chat). Editing adds a preview of a report and "Remove release" (`POST connections/{id}/addresses/remove`).
 * The whole release is sent on every save.
 */
export const AgentConnectionSlackChannelDrawer = ({ connection, channels, botName, address, initialChannelId = null, onClose }: AgentConnectionSlackChannelDrawerProps) => {
  const { t } = useTranslate();
  const confirm = useConfirm();
  const { api, writesAllowed, sharedAgentSpaceId, texts, viewer } = useAgentConnectionsContext();
  // only a manager of the system connections chooses the space; everyone else keeps what is stored
  const maySetSpace = viewer.mayManageSystemConnections;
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
  const [behaviour, setBehaviour] = useState<AgentConnectionAddressBehaviour>("WATCH");
  const [watchCooldownMinutes, setWatchCooldownMinutes] = useState(AGENT_CONNECTION_DEFAULT_WATCH_COOLDOWN_MINUTES);
  const [answersWithoutMention, setAnswersWithoutMention] = useState(true);
  const [agentSpaceId, setAgentSpaceId] = useState<number | null>(null);
  const [postingUse, setPostingUse] = useState<AgentConnectionAddressPostingUse>("NONE");
  const [audience, setAudience] = useState<AgentConnectionAddressAudience>("INTERNAL");
  const [requiredAccountRight, setRequiredAccountRight] = useState("");
  const [purposeName, setPurposeName] = useState("");
  const [submitError, setSubmitError] = useState<FormSubmitError | null>(null);
  const [openedValues, setOpenedValues] = useState<string | null>(null);

  // a new opening starts from the release (or the form's defaults)
  const openKey = connection === null ? null : `${connectionId}:${address?.externalAddress ?? ""}:${initialChannelId ?? ""}`;
  useEffect(() => {
    if (openKey === null) return;
    setChannelId(address?.externalAddress ?? initialChannelId);
    setSearchTerm("");
    setBehaviour(address !== null ? agentConnectionEffectiveBehaviourOf(address.behaviour) : "WATCH");
    setWatchCooldownMinutes(agentConnectionWatchCooldownOf(address));
    setAnswersWithoutMention(address?.answersWithoutMention !== false);
    setAgentSpaceId(address?.agentSpaceId ?? null);
    setPostingUse(isAgentConnectionAddressPostingUse(address?.postingUse) ? address.postingUse : "NONE");
    setAudience(address?.audience === "EXTERNAL" ? "EXTERNAL" : "INTERNAL");
    setRequiredAccountRight(address?.requiredAccountRight ?? "");
    setPurposeName(address?.purposeName ?? "");
    setSubmitError(null);
    setOpenedValues(
      address !== null
        ? formValuesKeyOf({
            behaviour: agentConnectionEffectiveBehaviourOf(address.behaviour),
            watchCooldownMinutes: agentConnectionWatchCooldownOf(address),
            answersWithoutMention: address.answersWithoutMention !== false,
            agentSpaceId: address.agentSpaceId ?? null,
            postingUse: isAgentConnectionAddressPostingUse(address.postingUse) ? address.postingUse : "NONE",
            audience: address.audience === "EXTERNAL" ? "EXTERNAL" : "INTERNAL",
            requiredAccountRight: address.requiredAccountRight ?? "",
            purposeName: address.purposeName ?? "",
          })
        : null,
    );
    // the opening decides; the address object of a later render is the same release
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [openKey]);

  const channel = channels.find((candidate) => candidate.channelId === channelId) ?? null;
  const channelName = channel?.name ?? address?.displayName ?? channelId ?? "";
  const shownChannels = useMemo(() => filterAgentConnectionSlackChannels(channels, searchTerm).filter((candidate) => candidate.isArchived !== true), [channels, searchTerm]);
  const isExternal = audience === "EXTERNAL";
  const settingsProblem = agentConnectionAddressSettingsProblemOf({ behaviour, audience, agentSpaceId });
  const cooldownIsOffered = AGENT_CONNECTION_WATCH_COOLDOWN_CHOICES.some((choice) => choice.minutes === watchCooldownMinutes);
  const spaceIsKnown = agentSpaceId === null || agentSpaceId === sharedAgentSpaceId;
  const spaceNameOf = (id: number) => (id === sharedAgentSpaceId ? texts.sharedAgentSpaceName : t("Space #%id%", { replacements: { id } }));
  const changeAudience = (next: AgentConnectionAddressAudience) => {
    setAudience(next);
    // a channel with external people never reads always and never works in a space
    if (next === "EXTERNAL") {
      if (behaviour === "ALWAYS") setBehaviour("WATCH");
      setAgentSpaceId(null);
    }
  };
  const isPending = upsertState.isLoading || removeState.isLoading;
  const rightIsKnown = requiredAccountRight === "" || rightChoices.some((choice) => choice.value === requiredAccountRight);
  const purposeIsKnown = purposeName === "" || purposeChoices.some((choice) => choice.value === purposeName);

  const handleSubmit = async () => {
    if (!writesAllowed || connectionId === undefined || channelId === null || settingsProblem !== null) return;
    setSubmitError(null);
    try {
      await upsertAddress({
        connectionId,
        externalAddress: channelId,
        displayName: agentConnectionSlackChannelLabel(channelName),
        behaviour,
        postingUse,
        audience,
        requiredAccountRight: requiredAccountRight === "" ? null : requiredAccountRight,
        purposeName: purposeName === "" ? null : purposeName,
        watchCooldownMinutes,
        answersWithoutMention,
        agentSpaceId: isExternal ? null : agentSpaceId,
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
                disabled={candidate === "ALWAYS" && isExternal}
                label={t(AGENT_CONNECTION_ADDRESS_BEHAVIOUR_TEXT[candidate].label, { context: "agent-connection-slack" })}
                hint={t(AGENT_CONNECTION_ADDRESS_BEHAVIOUR_TEXT[candidate].hint, { context: "agent-connection-slack", replacements: { botName } })}
                onSelect={() => setBehaviour(candidate)}
              />
            ))}
          </div>
        </FieldBlock>
        {behaviour === "WATCH" && (
          <div className="flex flex-wrap items-center gap-x-3 gap-y-2" role="group" aria-labelledby={`${idPrefix}-cooldown`}>
            <Label id={`${idPrefix}-cooldown`}>{t("Cooldown", { context: "agent-connection-slack" })}</Label>
            <SegmentedControl
              aria-label={t("Cooldown", { context: "agent-connection-slack" })}
              translate={false}
              value={cooldownValueOf(watchCooldownMinutes)}
              onValueChange={(value) => setWatchCooldownMinutes(Number(value))}
              options={[
                ...AGENT_CONNECTION_WATCH_COOLDOWN_CHOICES.map((choice) => ({ value: cooldownValueOf(choice.minutes), label: t(choice.label, { context: "agent-connection-slack" }) })),
                ...(cooldownIsOffered ? [] : [{ value: cooldownValueOf(watchCooldownMinutes), label: t("%minutes% min", { context: "agent-connection-slack", replacements: { minutes: watchCooldownMinutes } }) }]),
              ]}
            />
            <p className="basis-full text-xs text-muted-foreground">
              {t("Measured from %botName%’s last message or the last mention. Then the conversation ends; the next mention starts a new one.", { replacements: { botName } })}
            </p>
          </div>
        )}
        {behaviour !== "READ_WHEN_ASKED" && (
          <ToggleRow
            id={`${idPrefix}-without-mention`}
            checked={answersWithoutMention}
            onCheckedChange={setAnswersWithoutMention}
            title={t("Speaks up without @%botName% too", { replacements: { botName } })}
            hint={t("When a message is clearly meant for %botName% (“%botName%, can you …”). Someone says “that was not for you”: %botName% accepts it and stays silent.", { replacements: { botName } })}
          />
        )}
        <StatusCallout
          tone="info"
          size="compact"
          icon={Reply}
          title={t("Threads are conversations of their own", { context: "agent-connection-slack" })}
          description={t("A thread in which someone addresses %botName% or answers it runs as a conversation of its own, as long as the thread lives.", { replacements: { botName } })}
        />
        <FieldBlock label={t("Posts on its own", { context: "agent-connection-slack" })} labelId={`${idPrefix}-posting`}>
          <div role="radiogroup" aria-labelledby={`${idPrefix}-posting`} className="grid gap-2 sm:grid-cols-2">
            {AGENT_CONNECTION_ADDRESS_POSTING_USES.map((candidate) => (
              <ChoiceCard
                key={candidate}
                checked={postingUse === candidate}
                label={t(AGENT_CONNECTION_ADDRESS_POSTING_TEXT[candidate].label, { context: "agent-connection-slack" })}
                hint={t(AGENT_CONNECTION_ADDRESS_POSTING_TEXT[candidate].hint, { context: "agent-connection-slack", replacements: { botName } })}
                onSelect={() => setPostingUse(candidate)}
              />
            ))}
          </div>
        </FieldBlock>
        {isEditing && postingUse === "REPORTS" && <ReportPreview botName={botName} />}
        <div className="grid gap-4 sm:grid-cols-2">
          <FieldBlock
            label={t("Who reads along", { context: "agent-connection-slack" })}
            labelId={`${idPrefix}-audience`}
            hint={t("“Also external people” (Slack Connect, guests): %botName% names no internal data, “Always reads along” is off.", { replacements: { botName } })}
          >
            <SegmentedControl
              aria-label={t("Who reads along", { context: "agent-connection-slack" })}
              translate={false}
              value={audience}
              onValueChange={changeAudience}
              options={AGENT_CONNECTION_ADDRESS_AUDIENCES.map((candidate) => ({ value: candidate, label: t(AGENT_CONNECTION_ADDRESS_AUDIENCE_LABEL[candidate], { context: "agent-connection-slack" }) }))}
            />
          </FieldBlock>
          <FieldBlock
            label={t("Answers only admins with the right", { context: "agent-connection-slack" })}
            labelId={`${idPrefix}-right`}
            hint={t("Every answer runs with the rights of the person who is writing.", { context: "agent-connection-slack" })}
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
        </div>
        {maySetSpace && (
          <FieldBlock
            label={t("Conversations belong to the space", { context: "agent-connection-slack" })}
            labelId={`${idPrefix}-space`}
            hint={
              agentSpaceId === null
                ? isExternal
                  ? t("Not possible with “Also external people”.", { context: "agent-connection-slack" })
                  : t("Without a space %botName% uses only the rights of the person who is writing: no connections of a space and no earlier conversations of a space.", { replacements: { botName } })
                : undefined
            }
          >
            <Select
              value={agentSpaceId === null ? NO_CHOICE : String(agentSpaceId)}
              onValueChange={(value) => setAgentSpaceId(value === NO_CHOICE ? null : Number(value))}
              disabled={isExternal || (sharedAgentSpaceId === null && agentSpaceId === null)}
            >
              <SelectTrigger className="w-full" aria-labelledby={`${idPrefix}-space`}>
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value={NO_CHOICE}>{t("No space", { context: "agent-connection-slack" })}</SelectItem>
                {sharedAgentSpaceId !== null && <SelectItem value={String(sharedAgentSpaceId)}>{texts.sharedAgentSpaceName}</SelectItem>}
                {!spaceIsKnown && agentSpaceId !== null && <SelectItem value={String(agentSpaceId)}>{spaceNameOf(agentSpaceId)}</SelectItem>}
              </SelectContent>
            </Select>
            {agentSpaceId !== null && !isExternal && (
              <StatusCallout
                tone="warning"
                size="compact"
                title={t("Everyone in the channel sees what %botName% takes from the space", { replacements: { botName } })}
                description={t(
                  "Released drives, mails and earlier conversations of %space%. Choose it only when the channel holds members of %space% alone. Not possible with “Also external people”.",
                  { replacements: { space: spaceNameOf(agentSpaceId) } },
                )}
              />
            )}
          </FieldBlock>
        )}
        {settingsProblem !== null && (
          <StatusCallout
            tone="warning"
            size="compact"
            title={
              settingsProblem === "ALWAYS_EXTERNAL"
                ? t("A channel with external people cannot be read always.", { context: "agent-connection-slack" })
                : t("A channel with external people cannot work in a space.", { context: "agent-connection-slack" })
            }
          />
        )}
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
          isDirty={
            isEditing
              ? formValuesKeyOf({ behaviour, watchCooldownMinutes, answersWithoutMention, agentSpaceId, postingUse, audience, requiredAccountRight, purposeName }) !== openedValues
              : channelId !== null
          }
          secondary={
            <Button type="button" variant="outline" onClick={onClose} disabled={isPending}>
              {t("Cancel")}
            </Button>
          }
          primary={
            <Button type="submit" disabled={!writesAllowed || channelId === null || isPending || settingsProblem !== null} data-testid="agent-connection-slack-channel-save">
              {isPending ? t("Saving…") : isEditing ? t("Save") : t("Release channel", { context: "agent-connection-slack" })}
            </Button>
          }
        />
      </form>
    </FormDrawer>
  );
};

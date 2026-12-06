import { FormDialog, FormErrors, FormFieldFrame } from "@mgamadeus/ddd-admin-ui/form";
import { useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { type FormSubmitError, notify, toFormSubmitError } from "@mgamadeus/ddd-admin-ui/logic";
import { cn, Input, SegmentedControl } from "@mgamadeus/ddd-admin-ui/primitives";
import { Check } from "lucide-react";
import { useEffect, useState } from "react";
import { AGENT_CONNECTION_CAPABILITY_CONTEXT, AGENT_CONNECTION_CAPABILITY_LABEL, agentConnectionPortOf, GOOGLE_CONNECT_CAPABILITIES } from "./agent-connection-format";
import { useAgentConnectionsContext, useAgentConnectionVisibilityOptions } from "./agent-connections-context";
import type { AgentConnectionCapability, AgentConnectionVisibility } from "./agent-connections-types";
import { CapabilityIcon, ProviderLogo } from "./connection-logos";
import { useAgentConnect } from "./use-agent-connect";

interface ConnectDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
}

/**
 * "Connect Google": a name, what Google is asked for (Gmail, Calendar, Contacts, Drive; all by default) and who sees
 * the connection, all sent with the start; then Google's consent. Google returns to the host's return route with
 * `?connected=<id>` (or `?connectError=`); the panel of the surface that started it tells the outcome.
 */
export const ConnectGoogleDialog = ({ open, onOpenChange }: ConnectDialogProps) => {
  const { t } = useTranslate();
  const { writesAllowed, sharedAgentSpaceId, texts } = useAgentConnectionsContext();
  const visibilityOptions = useAgentConnectionVisibilityOptions();
  const [name, setName] = useState("");
  const [capabilities, setCapabilities] = useState<AgentConnectionCapability[]>([...GOOGLE_CONNECT_CAPABILITIES]);
  const [visibility, setVisibility] = useState<AgentConnectionVisibility>("OWNER_ONLY");
  const [submitError, setSubmitError] = useState<FormSubmitError | null>(null);
  const connect = useAgentConnect();

  // A fresh start per opening.
  useEffect(() => {
    if (!open) return;
    setName("");
    setCapabilities([...GOOGLE_CONNECT_CAPABILITIES]);
    setVisibility("OWNER_ONLY");
    setSubmitError(null);
  }, [open]);

  const handleSubmit = async () => {
    if (!writesAllowed || capabilities.length === 0) return;
    setSubmitError(null);
    try {
      await connect.start({ provider: "GOOGLE", displayName: name, capabilities, visibility, targetAgentSpaceId: sharedAgentSpaceId });
    } catch (error) {
      const failure = toFormSubmitError(error, t("Google could not be connected"));
      setSubmitError(failure);
      notify.submitError(failure);
    }
  };

  return (
    <FormDialog
      open={open}
      onOpenChange={onOpenChange}
      title={
        <span className="flex items-center gap-2">
          <ProviderLogo provider="GOOGLE" className="size-5" />
          {t("Connect Google")}
        </span>
      }
      description={t("%agentName% starts with read access. You raise the levels once the account is connected.", { replacements: { agentName: texts.agentName } })}
      submitLabel={t("Continue to Google")}
      pendingLabel={t("Opening Google…")}
      isPending={connect.isPending}
      isDirty={name.trim() !== ""}
      submitDisabled={!writesAllowed || capabilities.length === 0}
      onSubmit={(event) => {
        event.preventDefault();
        event.stopPropagation();
        void handleSubmit();
      }}
    >
      <div className="space-y-4">
        <FormErrors error={submitError} />
        <FormFieldFrame label={t("Name", { context: "agent-connection" })} description={t("What %agentName% calls this connection", { replacements: { agentName: texts.agentName } })}>
          {(control) => <Input {...control} name="displayName" value={name} onChange={(event) => setName(event.target.value)} maxLength={100} autoComplete="off" placeholder={t("e.g. Mail & Calendar")} />}
        </FormFieldFrame>
        <FormFieldFrame
          label={t("Access to", { context: "agent-connection" })}
          description={t("Google asks you to confirm exactly these.")}
          error={capabilities.length === 0 ? t("Choose at least one.") : undefined}
        >
          {() => (
            <fieldset aria-label={t("Access to", { context: "agent-connection" })} className="m-0 flex min-w-0 flex-wrap gap-2 border-0 p-0">
              {GOOGLE_CONNECT_CAPABILITIES.map((capability) => {
                const isPicked = capabilities.includes(capability);
                return (
                  <button
                    key={capability}
                    type="button"
                    aria-pressed={isPicked}
                    onClick={() => setCapabilities((current) => (isPicked ? current.filter((entry) => entry !== capability) : GOOGLE_CONNECT_CAPABILITIES.filter((entry) => entry === capability || current.includes(entry))))}
                    className={cn(
                      "inline-flex h-9 items-center gap-2 rounded-lg border px-3 text-sm font-medium transition-colors",
                      "focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none",
                      isPicked ? "border-primary bg-primary/10 text-foreground" : "bg-card text-muted-foreground hover:bg-muted",
                    )}
                  >
                    <CapabilityIcon provider="GOOGLE" capability={capability} className={isPicked ? undefined : "opacity-50 grayscale"} />
                    {t(AGENT_CONNECTION_CAPABILITY_LABEL[capability], { context: AGENT_CONNECTION_CAPABILITY_CONTEXT })}
                    {isPicked && <Check aria-hidden className="size-3.5 text-primary" />}
                  </button>
                );
              })}
            </fieldset>
          )}
        </FormFieldFrame>
        <FormFieldFrame label={t("Visible to", { context: "agent-connection" })} description={sharedAgentSpaceId !== null ? texts.sharedVisibilityHelp : texts.noShareTargetHelp}>
          {() => (
            <SegmentedControl
              aria-label={t("Visible to", { context: "agent-connection" })}
              value={visibility}
              onValueChange={setVisibility}
              options={visibilityOptions.map((option) => (option.value === "AGENT_SPACE" && sharedAgentSpaceId === null ? { ...option, disabled: true } : option))}
              height={36}
            />
          )}
        </FormFieldFrame>
      </div>
    </FormDialog>
  );
};

interface ImapForm {
  displayName: string;
  fromAddress: string;
  username: string;
  password: string;
  imapHost: string;
  imapPort: string;
  smtpHost: string;
  smtpPort: string;
}

const EMPTY_IMAP_FORM: ImapForm = { displayName: "", fromAddress: "", username: "", password: "", imapHost: "", imapPort: "993", smtpHost: "", smtpPort: "587" };

/**
 * "IMAP / SMTP" (any other mailbox): the server checks the login before it stores the connection
 * (`POST connections/imap`, the password stored encrypted). Sharing is a second request once the connection exists
 * (`POST connections/{id}/settings`), as the connect takes no visibility.
 */
export const ConnectImapDialog = ({ open, onOpenChange }: ConnectDialogProps) => {
  const { t } = useTranslate();
  const { api, writesAllowed, sharedAgentSpaceId, texts } = useAgentConnectionsContext();
  const visibilityOptions = useAgentConnectionVisibilityOptions();
  const [form, setForm] = useState<ImapForm>(EMPTY_IMAP_FORM);
  const [visibility, setVisibility] = useState<AgentConnectionVisibility>("OWNER_ONLY");
  const [submitError, setSubmitError] = useState<FormSubmitError | null>(null);
  const [connectImap, connectState] = api.useConnectAgentConnectionImapMutation();
  const [saveSettings, settingsState] = api.useUpdateAgentConnectionSettingsMutation();

  useEffect(() => {
    if (!open) return;
    setForm(EMPTY_IMAP_FORM);
    setVisibility("OWNER_ONLY");
    setSubmitError(null);
  }, [open]);

  const setField = (field: keyof ImapForm) => (value: string) => setForm((current) => ({ ...current, [field]: value }));
  const isComplete =
    form.fromAddress.trim() !== "" &&
    form.password !== "" &&
    form.imapHost.trim() !== "" &&
    form.smtpHost.trim() !== "" &&
    agentConnectionPortOf(form.imapPort) !== undefined &&
    agentConnectionPortOf(form.smtpPort) !== undefined;

  const handleSubmit = async () => {
    if (!writesAllowed || !isComplete) return;
    setSubmitError(null);
    try {
      const response = await connectImap({
        displayName: form.displayName.trim() || null,
        fromAddress: form.fromAddress.trim(),
        username: form.username.trim() || form.fromAddress.trim(),
        password: form.password,
        imapHost: form.imapHost.trim(),
        imapPort: agentConnectionPortOf(form.imapPort),
        smtpHost: form.smtpHost.trim(),
        smtpPort: agentConnectionPortOf(form.smtpPort),
      }).unwrap();
      const connectionId = response.connection?.connectionId;
      if (visibility === "AGENT_SPACE" && connectionId !== undefined && sharedAgentSpaceId !== null) {
        // a mailbox has mail alone: the space gets it for reading (a share names what the space gets)
        await saveSettings({ connectionId, visibility, targetAgentSpaceId: sharedAgentSpaceId, sharedCapabilities: ["MAIL"] }).unwrap();
      }
      notify.success(t("Mailbox connected"));
      onOpenChange(false);
    } catch (error) {
      const failure = toFormSubmitError(error, t("The mailbox could not be connected"));
      setSubmitError(failure);
      notify.submitError(failure);
    }
  };

  const textField = (field: keyof ImapForm, label: string, options: { type?: string; placeholder?: string; required?: boolean } = {}) => (
    <FormFieldFrame label={label} required={options.required}>
      {(control) => (
        <Input
          {...control}
          name={field}
          type={options.type ?? "text"}
          value={form[field]}
          onChange={(event) => setField(field)(event.target.value)}
          placeholder={options.placeholder}
          autoComplete={options.type === "password" ? "new-password" : "off"}
        />
      )}
    </FormFieldFrame>
  );

  return (
    <FormDialog
      open={open}
      onOpenChange={onOpenChange}
      title={t("Connect a mailbox (IMAP / SMTP)")}
      description={t("The server checks the login first. The password is stored encrypted.")}
      submitLabel={t("Connect", { context: "agent-connection" })}
      pendingLabel={t("Checking the login…")}
      isPending={connectState.isLoading || settingsState.isLoading}
      isDirty={form.fromAddress !== "" || form.password !== ""}
      submitDisabled={!writesAllowed || !isComplete}
      className="sm:max-w-xl"
      onSubmit={(event) => {
        event.preventDefault();
        event.stopPropagation();
        void handleSubmit();
      }}
    >
      <div className="space-y-4">
        <FormErrors error={submitError} />
        {textField("displayName", t("Name", { context: "agent-connection" }), { placeholder: t("e.g. Info mailbox") })}
        <div className="grid gap-4 sm:grid-cols-2">
          {textField("fromAddress", t("Mail address"), { type: "email", placeholder: texts.imapAddressPlaceholder, required: true })}
          {textField("username", t("User name"), { placeholder: t("Default: the mail address") })}
        </div>
        {textField("password", t("Password"), { type: "password", required: true })}
        <div className="grid grid-cols-[1fr_6rem] gap-4">
          {textField("imapHost", t("IMAP server"), { placeholder: "imap.example.com", required: true })}
          {textField("imapPort", t("Port"), { required: true })}
        </div>
        <div className="grid grid-cols-[1fr_6rem] gap-4">
          {textField("smtpHost", t("SMTP server"), { placeholder: "smtp.example.com", required: true })}
          {textField("smtpPort", t("Port"), { required: true })}
        </div>
        <FormFieldFrame label={t("Visible to", { context: "agent-connection" })}>
          {() => (
            <SegmentedControl
              aria-label={t("Visible to", { context: "agent-connection" })}
              value={visibility}
              onValueChange={setVisibility}
              options={visibilityOptions.map((option) => (option.value === "AGENT_SPACE" && sharedAgentSpaceId === null ? { ...option, disabled: true } : option))}
              height={36}
            />
          )}
        </FormFieldFrame>
      </div>
    </FormDialog>
  );
};

/**
 * "Slack": the agent's Slack bot as a system connection of the shared space (`POST system/slack`, the system right
 * only). The bot's token is a server secret; this only names the connection.
 */
export const ConnectSlackDialog = ({ open, onOpenChange }: ConnectDialogProps) => {
  const { t } = useTranslate();
  const { api, writesAllowed, texts } = useAgentConnectionsContext();
  const [name, setName] = useState("");
  const [submitError, setSubmitError] = useState<FormSubmitError | null>(null);
  const [connectSlack, connectState] = api.useConnectAgentConnectionSlackMutation();

  useEffect(() => {
    if (!open) return;
    setName("");
    setSubmitError(null);
  }, [open]);

  const handleSubmit = async () => {
    if (!writesAllowed) return;
    setSubmitError(null);
    try {
      await connectSlack({ displayName: name.trim() || null }).unwrap();
      notify.success(t("Slack connected"));
      onOpenChange(false);
    } catch (error) {
      const failure = toFormSubmitError(error, t("Slack could not be connected"));
      setSubmitError(failure);
      notify.submitError(failure);
    }
  };

  return (
    <FormDialog
      open={open}
      onOpenChange={onOpenChange}
      title={
        <span className="flex items-center gap-2">
          <ProviderLogo provider="SLACK" className="size-5" />
          {t("Connect %agentName%’s Slack bot", { replacements: { agentName: texts.agentName } })}
        </span>
      }
      description={texts.slackBotDescription}
      submitLabel={t("Connect", { context: "agent-connection" })}
      pendingLabel={t("Saving…")}
      isPending={connectState.isLoading}
      isDirty={name.trim() !== ""}
      submitDisabled={!writesAllowed}
      onSubmit={(event) => {
        event.preventDefault();
        event.stopPropagation();
        void handleSubmit();
      }}
    >
      <div className="space-y-4">
        <FormErrors error={submitError} />
        <FormFieldFrame label={t("Name", { context: "agent-connection" })} description={t("What %agentName% calls this connection", { replacements: { agentName: texts.agentName } })}>
          {(control) => <Input {...control} name="displayName" value={name} onChange={(event) => setName(event.target.value)} maxLength={100} autoComplete="off" placeholder={texts.slackNamePlaceholder} />}
        </FormFieldFrame>
      </div>
    </FormDialog>
  );
};

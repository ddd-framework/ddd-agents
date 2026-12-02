/** The call's end reasons the band words differently (`AgentVoiceCall::END_REASON_*`). */
export const AGENT_VOICE_CALL_END_REASON_ENDED_BY_AGENT = "ENDED_BY_AGENT";
export const AGENT_VOICE_CALL_END_REASON_LIMIT_REACHED = "LIMIT_REACHED";
/** The connection to the voice provider broke while the call ran; nobody hung up. */
export const AGENT_VOICE_CALL_END_REASON_PROVIDER_CONNECTION_LOST = "PROVIDER_CONNECTION_LOST";
/** The voice model gave the caller no answer, also after a reminder. */
export const AGENT_VOICE_CALL_END_REASON_PROVIDER_STALLED = "PROVIDER_STALLED";

import type { InjectableBaseApi } from "@mgamadeus/ddd-admin-ui/logic/pure";
import { AgentsClientError } from "../../contract/conversation";

/** The store's dispatch of the host (`store.dispatch`, `useDispatch()`): it runs a started query. */
export type InjectedQueryDispatch = (action: unknown) => unknown;

interface InitiatedQuery<TData> {
  unwrap: () => Promise<TData>;
  unsubscribe?: () => void;
}

interface InitiableEndpoint {
  initiate?: (arg: unknown, options?: { subscribe?: boolean; forceRefetch?: boolean }) => unknown;
}

/** The HTTP status of an RTK Query failure (`{ status: 404, data }`), else null. */
const statusOf = (failure: unknown): number | null => {
  const status = failure !== null && typeof failure === "object" ? (failure as { status?: unknown }).status : undefined;
  return typeof status === "number" ? status : null;
};

/** A failure of a read as the chat's error shape (`AgentsClientError`), with its HTTP status. */
export const toAgentsClientErrorOfRead = (failure: unknown): AgentsClientError => {
  if (failure instanceof AgentsClientError) return failure;
  const httpStatus = statusOf(failure);
  const kind = httpStatus === 404 ? "notFound" : httpStatus === 403 || httpStatus === 401 ? "forbidden" : httpStatus === null ? "network" : "other";
  return new AgentsClientError(kind, { httpStatus });
};

/**
 * Runs one query an entry injected into the host's api (by its endpoint name) once, outside a component: for a port
 * function of a read-only client, which answers a promise. Nothing stays subscribed; the answer is read fresh.
 */
export const readInjectedQuery = async <TData>(baseApi: InjectableBaseApi, dispatch: InjectedQueryDispatch, endpointName: string, arg: unknown): Promise<TData> => {
  const endpoint = (baseApi as unknown as { endpoints?: Record<string, InitiableEndpoint> }).endpoints?.[endpointName];
  if (!endpoint?.initiate) throw new AgentsClientError("other", { message: `The api has no endpoint ${endpointName}.` });
  const started = dispatch(endpoint.initiate(arg, { subscribe: false, forceRefetch: true })) as InitiatedQuery<TData>;
  try {
    return await started.unwrap();
  } catch (failure) {
    throw toAgentsClientErrorOfRead(failure);
  }
};

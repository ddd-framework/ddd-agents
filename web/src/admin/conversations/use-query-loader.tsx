import type { ApiQueryHook } from "@mgamadeus/ddd-admin-ui/logic/pure";
import { type ReactNode, useCallback, useEffect, useRef, useState } from "react";

interface PendingLoad<TArg> {
  key: string;
  arg: TArg;
}

interface Settlers<TData> {
  resolve: (data: TData) => void;
  reject: (error: unknown) => void;
}

interface QueryRunnerProps<TArg, TData> {
  useQuery: ApiQueryHook<TArg, TData>;
  arg: TArg;
  onSettled: (outcome: { data: TData } | { error: unknown }) => void;
}

/** Runs one query and reports its answer; draws nothing. */
const QueryRunner = <TArg, TData>({ useQuery, arg, onSettled }: QueryRunnerProps<TArg, TData>) => {
  const result = useQuery(arg);
  const { currentData, isError, error } = result;
  useEffect(() => {
    if (currentData !== undefined) onSettled({ data: currentData });
    else if (isError) onSettled({ error });
  }, [currentData, isError, error, onSettled]);
  return null;
};

/**
 * A query hook as a function that answers a promise, for a block that asks for data on a click (the whole diff of a
 * file change): `load(arg)` mounts a runner that calls the hook and settles the promise with its answer. Reads stay
 * queries (cached, never held back by a write lock). Render `runners` once, anywhere in the component.
 */
export const useQueryLoader = <TArg, TData>(
  useQuery: ApiQueryHook<TArg, TData>,
  keyOf: (arg: TArg) => string,
): readonly [(arg: TArg) => Promise<TData>, ReactNode] => {
  const [pendingLoads, setPendingLoads] = useState<PendingLoad<TArg>[]>([]);
  const settlersByKey = useRef(new Map<string, Settlers<TData>[]>());

  const load = useCallback(
    (arg: TArg) =>
      new Promise<TData>((resolve, reject) => {
        const key = keyOf(arg);
        const settlers = settlersByKey.current.get(key) ?? [];
        settlers.push({ resolve, reject });
        settlersByKey.current.set(key, settlers);
        setPendingLoads((current) => (current.some((pendingLoad) => pendingLoad.key === key) ? current : [...current, { key, arg }]));
      }),
    [keyOf],
  );

  const settle = useCallback((key: string, outcome: { data: TData } | { error: unknown }) => {
    const settlers = settlersByKey.current.get(key) ?? [];
    settlersByKey.current.delete(key);
    for (const settler of settlers) {
      if ("data" in outcome) settler.resolve(outcome.data);
      else settler.reject(outcome.error);
    }
    setPendingLoads((current) => current.filter((pendingLoad) => pendingLoad.key !== key));
  }, []);

  const runners = pendingLoads.map((pendingLoad) => (
    <QueryRunner key={pendingLoad.key} useQuery={useQuery} arg={pendingLoad.arg} onSettled={(outcome) => settle(pendingLoad.key, outcome)} />
  ));
  return [load, runners] as const;
};

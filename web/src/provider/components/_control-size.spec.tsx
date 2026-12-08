// @vitest-environment jsdom
import { cleanup, render, screen } from "@testing-library/react";
import { afterEach, describe, expect, it } from "vitest";
import { AgentsProvider } from "../AgentsProvider";
import { Checkbox, DateInput, RadioGroup, Select, Tabs, TextArea, TextInput } from "./index";
import type { AgentsSelectProps, AgentsTabsProps } from "./types";

/**
 * The density of the form controls (`size`, `AgentsControlSize`) and the caller's `className`: the default controls
 * draw `compact` with their `--compact` class and put the class on their root; without either nothing changes; a host
 * binding receives both and may ignore them.
 */

afterEach(cleanup);

describe("the size and class of the form controls", () => {
  it("the default controls draw compact with their modifier and take the caller's class", () => {
    const { container } = render(
      <>
        <Checkbox size="compact" className="mine" label="One" translate={false} />
        <TextInput size="compact" className="mine" testId="text" />
        <TextArea size="compact" className="mine" testId="area" />
        <Select size="compact" className="mine" value="a" options={[{ value: "a", label: "A" }]} onChange={() => undefined} testId="select" />
        <Tabs size="compact" className="mine" value="a" options={[{ value: "a", label: "A" }]} onChange={() => undefined} ariaLabel="Level" />
        <RadioGroup size="compact" className="mine" name="r" value="a" options={[{ value: "a", label: "A" }]} onChange={() => undefined} />
        <DateInput size="compact" className="mine" locale="en_US" />
      </>,
    );
    for (const [selector, modifier] of [
      [".agents-checkbox", "agents-checkbox--compact"],
      [".agents-text-input", "agents-text-input--compact"],
      [".agents-text-area", "agents-text-area--compact"],
      [".agents-select", "agents-select--compact"],
      [".agents-tabs", "agents-tabs--compact"],
      [".agents-radio-group", "agents-radio-group--compact"],
      [".agents-date-input", "agents-date-input--compact"],
    ] as const) {
      const element = container.querySelector(selector);
      expect(element?.classList.contains(modifier), selector).toBe(true);
      expect(element?.classList.contains("mine"), selector).toBe(true);
    }
  });

  it("without a size the controls keep their classes as they were", () => {
    const { container } = render(
      <>
        <Select value="a" options={[{ value: "a", label: "A" }]} onChange={() => undefined} />
        <Tabs value="a" options={[{ value: "a", label: "A" }]} onChange={() => undefined} />
        <Checkbox label="One" translate={false} size="default" />
      </>,
    );
    expect(container.querySelector("select")?.className).toBe("agents-select");
    expect(container.querySelector('[role="tablist"]')?.className).toBe("agents-tabs");
    expect(container.querySelector("label")?.className).toBe("agents-checkbox");
  });

  it("a host binding receives size and className, and one that ignores them still works", () => {
    const received: Array<Pick<AgentsSelectProps, "size" | "className">> = [];
    const HostSelect = (props: AgentsSelectProps) => {
      received.push({ size: props.size, className: props.className });
      return <select data-testid="host-select" value={props.value} onChange={(event) => props.onChange(event.target.value)} />;
    };
    // an older binding: no idea of `size` or `className`
    const OlderHostTabs = ({ options, value, onChange }: AgentsTabsProps) => (
      <div role="tablist">
        {options.map((option) => (
          <button key={option.value} type="button" role="tab" aria-selected={option.value === value} onClick={() => onChange(option.value)}>
            {option.label}
          </button>
        ))}
      </div>
    );
    render(
      <AgentsProvider environment={{ components: { Select: HostSelect, Tabs: OlderHostTabs } }}>
        <Select size="compact" className="mine" value="a" options={[]} onChange={() => undefined} />
        <Tabs size="compact" value="a" options={[{ value: "a", label: "A" }]} onChange={() => undefined} />
      </AgentsProvider>,
    );
    expect(received[received.length - 1]).toEqual({ size: "compact", className: "mine" });
    expect(screen.getByRole("tab", { name: "A" })).toBeTruthy();
  });
});

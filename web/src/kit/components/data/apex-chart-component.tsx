import { lazy, Suspense, type ComponentType } from "react";
import type { Props as ReactApexChartProps } from "react-apexcharts";

/**
 * ApexCharts behind a dynamic `import()`, as KaTeX and Mermaid are (`../rich/rich-libraries.ts`): the kit's component
 * files are imported eagerly by the folder registry, so a static import here would put ApexCharts into the bundle of
 * every entry that reaches the kit. It loads once per page, on the first chart drawn, as its own chunk; a failed load
 * is forgotten so the next chart retries.
 */

type ApexChartComponent = ComponentType<ReactApexChartProps>;

let apexChartPromise: Promise<{ default: ApexChartComponent }> | undefined;
/** The component once loaded: a chart after the first draws at once, without a pass through Suspense. */
let loadedApexChart: ApexChartComponent | undefined;

/**
 * The `react-apexcharts` component, whatever the bundler made of its CommonJS export: the app build hands the
 * component itself, the Storybook / preview Vite dev server the module object with the component on `default`
 * (rendering that object throws "Element type is invalid … got: object").
 */
export const loadApexChart = (): Promise<{ default: ApexChartComponent }> => {
  apexChartPromise ??= import("react-apexcharts")
    .then((apexChartModule) => {
      const exported = apexChartModule.default as unknown as ApexChartComponent & { default?: ApexChartComponent };
      loadedApexChart = exported.default ?? exported;
      return { default: loadedApexChart };
    })
    .catch((error: unknown) => {
      apexChartPromise = undefined;
      throw error;
    });
  return apexChartPromise;
};

const LazyApexChart = lazy(loadApexChart);

/**
 * The ApexCharts component of the kit: the library loads on the first render; until it is there the chart's box
 * keeps its height, so nothing jumps when the plot arrives.
 */
export const ApexChart: ApexChartComponent = (props) => {
  const LoadedApexChart = loadedApexChart;
  if (LoadedApexChart !== undefined) return <LoadedApexChart {...props} />;
  return (
    <Suspense fallback={<div style={{ height: props.height ?? undefined }} data-testid="apex-chart-loading" aria-hidden />}>
      <LazyApexChart {...props} />
    </Suspense>
  );
};

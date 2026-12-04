import * as React from 'react';
import * as ReactDom from 'react-dom';
import { Version } from '@microsoft/sp-core-library';
import {
  type IPropertyPaneConfiguration,
  PropertyPaneTextField
} from '@microsoft/sp-property-pane';
import { BaseClientSideWebPart } from '@microsoft/sp-webpart-base';
import { AadHttpClient, HttpClientResponse } from '@microsoft/sp-http';

import * as strings from 'MyTasksWebPartStrings';
import MyTasks from './components/MyTasks';
import type { IDistrictTask, IMyTasksProps } from './components/IMyTasksProps';

export interface IMyTasksWebPartProps {
  /**
   * Laravel app origin, no trailing slash. Example: https://checklist.flcoe.org
   */
  apiBaseUrl: string;
  /**
   * Entra Application ID URI / resource for AadHttpClient.
   * Example: api://xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx
   */
  apiResource: string;
}

interface IMeTasksResponse {
  user?: { display_name?: string; email?: string };
  tasks?: IDistrictTask[];
}

export default class MyTasksWebPart extends BaseClientSideWebPart<IMyTasksWebPartProps> {

  public render(): void {
    const element: React.ReactElement<IMyTasksProps> = React.createElement(
      MyTasks,
      {
        apiBaseUrl: (this.properties.apiBaseUrl || '').replace(/\/$/, ''),
        apiResource: (this.properties.apiResource || '').trim(),
        hasTeamsContext: !!this.context.sdks.microsoftTeams,
        loadTasks: this._loadTasks
      }
    );

    ReactDom.render(element, this.domElement);
  }

  protected onDispose(): void {
    ReactDom.unmountComponentAtNode(this.domElement);
  }

  protected get dataVersion(): Version {
    return Version.parse('1.0');
  }

  private _loadTasks = async (): Promise<{ tasks: IDistrictTask[]; userDisplayName?: string }> => {
    const apiBaseUrl = (this.properties.apiBaseUrl || '').replace(/\/$/, '');
    const apiResource = (this.properties.apiResource || '').trim();

    if (!apiBaseUrl || !apiResource) {
      throw new Error('API base URL and API resource are required.');
    }

    const client: AadHttpClient = await this.context.aadHttpClientFactory.getClient(apiResource);
    const response: HttpClientResponse = await client.get(
      `${apiBaseUrl}/api/me/tasks`,
      AadHttpClient.configurations.v1
    );

    if (!response.ok) {
      let detail = '';
      try {
        const body = await response.json();
        detail = body?.message ? `: ${body.message}` : '';
      } catch {
        /* ignore non-JSON error bodies */
      }
      throw new Error(`API request failed (${response.status})${detail}`);
    }

    const payload = (await response.json()) as IMeTasksResponse;

    return {
      tasks: Array.isArray(payload.tasks) ? payload.tasks : [],
      userDisplayName: payload.user?.display_name || this.context.pageContext.user.displayName
    };
  };

  protected getPropertyPaneConfiguration(): IPropertyPaneConfiguration {
    return {
      pages: [
        {
          header: {
            description: strings.PropertyPaneDescription
          },
          groups: [
            {
              groupName: strings.BasicGroupName,
              groupFields: [
                PropertyPaneTextField('apiBaseUrl', {
                  label: strings.ApiBaseUrlFieldLabel,
                  description: strings.ApiBaseUrlFieldDescription
                }),
                PropertyPaneTextField('apiResource', {
                  label: strings.ApiResourceFieldLabel,
                  description: strings.ApiResourceFieldDescription
                })
              ]
            }
          ]
        }
      ]
    };
  }
}

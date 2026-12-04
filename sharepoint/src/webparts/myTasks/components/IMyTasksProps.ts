export interface IDistrictTaskSchool {
  id: number;
  name: string;
  code?: string;
}

export interface IDistrictTask {
  id: number;
  title: string;
  due_date?: string;
  display_status: 'pending' | 'due_soon' | 'past_due' | 'completed' | 'cancelled' | string;
  is_past_due?: boolean;
  is_due_soon?: boolean;
  school?: IDistrictTaskSchool;
}

export interface IMyTasksProps {
  apiBaseUrl: string;
  apiResource: string;
  hasTeamsContext: boolean;
  loadTasks: () => Promise<{ tasks: IDistrictTask[]; userDisplayName?: string }>;
}

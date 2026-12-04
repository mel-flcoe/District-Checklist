import * as React from 'react';
import styles from './MyTasks.module.scss';
import type { IDistrictTask, IMyTasksProps } from './IMyTasksProps';

interface IMyTasksState {
  loading: boolean;
  error?: string;
  tasks: IDistrictTask[];
  userDisplayName: string;
}

function formatDueDate(value?: string): string {
  if (!value) {
    return '—';
  }

  // Keep YYYY-MM-DD stable across locales / timezones (API uses America/New_York dates).
  return value;
}

function statusLabel(status: string): string {
  return status.replace(/_/g, ' ');
}

function badgeClass(status: string): string {
  switch (status) {
    case 'past_due':
      return `${styles.badge} ${styles.badgePastDue}`;
    case 'due_soon':
      return `${styles.badge} ${styles.badgeDueSoon}`;
    case 'pending':
      return `${styles.badge} ${styles.badgePending}`;
    default:
      return `${styles.badge} ${styles.badgeOther}`;
  }
}

export default class MyTasks extends React.Component<IMyTasksProps, IMyTasksState> {
  public constructor(props: IMyTasksProps) {
    super(props);
    this.state = {
      loading: true,
      tasks: [],
      userDisplayName: ''
    };
  }

  public componentDidMount(): void {
    this.refresh().catch(() => {
      /* handled in refresh */
    });
  }

  public componentDidUpdate(prevProps: IMyTasksProps): void {
    if (
      prevProps.apiBaseUrl !== this.props.apiBaseUrl ||
      prevProps.apiResource !== this.props.apiResource
    ) {
      this.refresh().catch(() => {
        /* handled in refresh */
      });
    }
  }

  private async refresh(): Promise<void> {
    if (!this.props.apiBaseUrl || !this.props.apiResource) {
      this.setState({
        loading: false,
        error: 'Configure API base URL and API resource (Application ID URI) in the web part properties.',
        tasks: []
      });
      return;
    }

    this.setState({ loading: true, error: undefined });

    try {
      const result = await this.props.loadTasks();
      this.setState({
        loading: false,
        error: undefined,
        tasks: result.tasks || [],
        userDisplayName: result.userDisplayName || ''
      });
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to load tasks.';
      this.setState({ loading: false, error: message, tasks: [] });
    }
  }

  public render(): React.ReactElement<IMyTasksProps> {
    const { hasTeamsContext } = this.props;
    const { loading, error, tasks, userDisplayName } = this.state;

    return (
      <section className={`${styles.myTasks} ${hasTeamsContext ? styles.teams : ''}`}>
        <div className={styles.header}>
          <h2 className={styles.title}>My District Checklist tasks</h2>
          {userDisplayName ? (
            <p className={styles.subtitle}>{userDisplayName}</p>
          ) : null}
        </div>

        {loading ? <p className={styles.status}>Loading your tasks…</p> : null}
        {error ? <p className={styles.error} role="alert">{error}</p> : null}

        {!loading && !error && tasks.length === 0 ? (
          <p className={styles.status}>No open tasks assigned to you.</p>
        ) : null}

        {!loading && !error && tasks.length > 0 ? (
          <div className={styles.tableWrap}>
            <table className={styles.table}>
              <thead>
                <tr>
                  <th scope="col">Title</th>
                  <th scope="col">School</th>
                  <th scope="col">Due</th>
                  <th scope="col">Status</th>
                </tr>
              </thead>
              <tbody>
                {tasks.map((task) => (
                  <tr
                    key={task.id}
                    className={task.display_status === 'past_due' ? styles.rowPastDue : undefined}
                  >
                    <td>{task.title}</td>
                    <td>{task.school && task.school.name ? task.school.name : '—'}</td>
                    <td>{formatDueDate(task.due_date)}</td>
                    <td>
                      <span className={badgeClass(task.display_status)}>
                        {statusLabel(task.display_status)}
                      </span>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        ) : null}
      </section>
    );
  }
}

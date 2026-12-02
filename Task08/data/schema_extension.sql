PRAGMA foreign_keys = ON;

BEGIN;

CREATE TABLE employee_services (
    employee_id INTEGER NOT NULL,
    service_id INTEGER NOT NULL,
    PRIMARY KEY (employee_id, service_id),
    FOREIGN KEY (employee_id) REFERENCES employees(id) ON UPDATE CASCADE ON DELETE CASCADE,
    FOREIGN KEY (service_id) REFERENCES services(id) ON UPDATE CASCADE ON DELETE RESTRICT
);

CREATE INDEX idx_employee_services_service ON employee_services(service_id, employee_id);

INSERT INTO employee_services (employee_id, service_id) VALUES
    (1, 1), (1, 3), (1, 4), (1, 7),
    (2, 2), (2, 5), (3, 2), (4, 6), (5, 3);

COMMIT;

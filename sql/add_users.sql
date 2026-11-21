CREATE TABLE IF NOT EXISTS users (
    id bigint unsigned auto_increment primary key ,
    email varchar(254) not null,
    password_hash varchar(255) not null,
    created_at timestamp not null default current_timestamp,

    unique key uq_users_email (email)
) engine=InnoDB default charset=utf8mb4;

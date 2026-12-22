--
-- PostgreSQL database dump
--

\restrict QHJFEUAmoHj8sBQ4CNNIBiMlToLAyfr2J6IEIv6OIKYDCviejjRtaANgCmZMQC8

-- Dumped from database version 17.12
-- Dumped by pg_dump version 18.6

SET statement_timeout = 0;
SET lock_timeout = 0;
SET idle_in_transaction_session_timeout = 0;
SET transaction_timeout = 0;
SET client_encoding = 'UTF8';
SET standard_conforming_strings = on;
SELECT pg_catalog.set_config('search_path', '', false);
SET check_function_bodies = false;
SET xmloption = content;
SET client_min_messages = warning;
SET row_security = off;

--
-- Name: public; Type: SCHEMA; Schema: -; Owner: -
--

CREATE SCHEMA public;


--
-- Name: SCHEMA public; Type: COMMENT; Schema: -; Owner: -
--

COMMENT ON SCHEMA public IS 'standard public schema';


--
-- Name: log_question_verification(); Type: FUNCTION; Schema: public; Owner: -
--

CREATE FUNCTION public.log_question_verification() RETURNS trigger
    LANGUAGE plpgsql
    AS $$
BEGIN
    IF (OLD.verified_at IS NULL AND NEW.verified_at IS NOT NULL) THEN
        INSERT INTO audit_logs (event_type, table_name, record_id, user_id, payload)
        VALUES (
            'question_verified',
            'questions',
            NEW.id,
            NEW.reviewed_by,
            jsonb_build_object('verified_at', NEW.verified_at, 'reviewer_id', NEW.reviewed_by)
        );
    END IF;
    RETURN NEW;
END;
$$;


SET default_tablespace = '';

SET default_table_access_method = heap;

--
-- Name: audit_logs; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.audit_logs (
    id bigint NOT NULL,
    event_type character varying(50) NOT NULL,
    table_name character varying(50) NOT NULL,
    record_id bigint NOT NULL,
    user_id bigint,
    payload jsonb,
    created_at timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);
ALTER TABLE ONLY public.audit_logs ALTER COLUMN id SET (pg_attver=168737920);
ALTER TABLE ONLY public.audit_logs ALTER COLUMN event_type SET (pg_attver=168737920);
ALTER TABLE ONLY public.audit_logs ALTER COLUMN table_name SET (pg_attver=168737920);
ALTER TABLE ONLY public.audit_logs ALTER COLUMN record_id SET (pg_attver=168737920);
ALTER TABLE ONLY public.audit_logs ALTER COLUMN user_id SET (pg_attver=168737920);
ALTER TABLE ONLY public.audit_logs ALTER COLUMN payload SET (pg_attver=168737920);
ALTER TABLE ONLY public.audit_logs ALTER COLUMN created_at SET (pg_attver=168737920);


--
-- Name: audit_logs_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.audit_logs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: audit_logs_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.audit_logs_id_seq OWNED BY public.audit_logs.id;


--
-- Name: cache; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.cache (
    key character varying(255) NOT NULL,
    value text NOT NULL,
    expiration integer NOT NULL
);
ALTER TABLE ONLY public.cache ALTER COLUMN key SET (pg_attver=167942976);
ALTER TABLE ONLY public.cache ALTER COLUMN value SET (pg_attver=167942976);
ALTER TABLE ONLY public.cache ALTER COLUMN expiration SET (pg_attver=167942976);


--
-- Name: cache_locks; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.cache_locks (
    key character varying(255) NOT NULL,
    owner character varying(255) NOT NULL,
    expiration integer NOT NULL
);
ALTER TABLE ONLY public.cache_locks ALTER COLUMN key SET (pg_attver=167965640);
ALTER TABLE ONLY public.cache_locks ALTER COLUMN owner SET (pg_attver=167965640);
ALTER TABLE ONLY public.cache_locks ALTER COLUMN expiration SET (pg_attver=167965640);


--
-- Name: failed_jobs; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.failed_jobs (
    id bigint NOT NULL,
    uuid character varying(255) NOT NULL,
    connection text NOT NULL,
    queue text NOT NULL,
    payload text NOT NULL,
    exception text NOT NULL,
    failed_at timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);
ALTER TABLE ONLY public.failed_jobs ALTER COLUMN id SET (pg_attver=168050088);
ALTER TABLE ONLY public.failed_jobs ALTER COLUMN uuid SET (pg_attver=168050088);
ALTER TABLE ONLY public.failed_jobs ALTER COLUMN connection SET (pg_attver=168050088);
ALTER TABLE ONLY public.failed_jobs ALTER COLUMN queue SET (pg_attver=168050088);
ALTER TABLE ONLY public.failed_jobs ALTER COLUMN payload SET (pg_attver=168050088);
ALTER TABLE ONLY public.failed_jobs ALTER COLUMN exception SET (pg_attver=168050088);
ALTER TABLE ONLY public.failed_jobs ALTER COLUMN failed_at SET (pg_attver=168050088);


--
-- Name: failed_jobs_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.failed_jobs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: failed_jobs_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.failed_jobs_id_seq OWNED BY public.failed_jobs.id;


--
-- Name: feedbacks; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.feedbacks (
    id bigint NOT NULL,
    name character varying(100) NOT NULL,
    email character varying(150) NOT NULL,
    category character varying(20) NOT NULL,
    subject character varying(150) NOT NULL,
    message text NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);
ALTER TABLE ONLY public.feedbacks ALTER COLUMN id SET (pg_attver=168087632);
ALTER TABLE ONLY public.feedbacks ALTER COLUMN name SET (pg_attver=168087632);
ALTER TABLE ONLY public.feedbacks ALTER COLUMN email SET (pg_attver=168087632);
ALTER TABLE ONLY public.feedbacks ALTER COLUMN category SET (pg_attver=168087632);
ALTER TABLE ONLY public.feedbacks ALTER COLUMN subject SET (pg_attver=168087632);
ALTER TABLE ONLY public.feedbacks ALTER COLUMN message SET (pg_attver=168087632);
ALTER TABLE ONLY public.feedbacks ALTER COLUMN created_at SET (pg_attver=168087632);
ALTER TABLE ONLY public.feedbacks ALTER COLUMN updated_at SET (pg_attver=168087632);


--
-- Name: feedbacks_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.feedbacks_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: feedbacks_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.feedbacks_id_seq OWNED BY public.feedbacks.id;


--
-- Name: job_batches; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.job_batches (
    id character varying(255) NOT NULL,
    name character varying(255) NOT NULL,
    total_jobs integer NOT NULL,
    pending_jobs integer NOT NULL,
    failed_jobs integer NOT NULL,
    failed_job_ids text NOT NULL,
    options text,
    cancelled_at integer,
    created_at integer NOT NULL,
    finished_at integer
);
ALTER TABLE ONLY public.job_batches ALTER COLUMN id SET (pg_attver=168019472);
ALTER TABLE ONLY public.job_batches ALTER COLUMN name SET (pg_attver=168019472);
ALTER TABLE ONLY public.job_batches ALTER COLUMN total_jobs SET (pg_attver=168019472);
ALTER TABLE ONLY public.job_batches ALTER COLUMN pending_jobs SET (pg_attver=168019472);
ALTER TABLE ONLY public.job_batches ALTER COLUMN failed_jobs SET (pg_attver=168019472);
ALTER TABLE ONLY public.job_batches ALTER COLUMN failed_job_ids SET (pg_attver=168019472);
ALTER TABLE ONLY public.job_batches ALTER COLUMN options SET (pg_attver=168019472);
ALTER TABLE ONLY public.job_batches ALTER COLUMN cancelled_at SET (pg_attver=168019472);
ALTER TABLE ONLY public.job_batches ALTER COLUMN created_at SET (pg_attver=168019472);
ALTER TABLE ONLY public.job_batches ALTER COLUMN finished_at SET (pg_attver=168019472);


--
-- Name: jobs; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.jobs (
    id bigint NOT NULL,
    queue character varying(255) NOT NULL,
    payload text NOT NULL,
    attempts smallint NOT NULL,
    reserved_at integer,
    available_at integer NOT NULL,
    created_at integer NOT NULL
);
ALTER TABLE ONLY public.jobs ALTER COLUMN id SET (pg_attver=167994432);
ALTER TABLE ONLY public.jobs ALTER COLUMN queue SET (pg_attver=167994432);
ALTER TABLE ONLY public.jobs ALTER COLUMN payload SET (pg_attver=167994432);
ALTER TABLE ONLY public.jobs ALTER COLUMN attempts SET (pg_attver=167994432);
ALTER TABLE ONLY public.jobs ALTER COLUMN reserved_at SET (pg_attver=167994432);
ALTER TABLE ONLY public.jobs ALTER COLUMN available_at SET (pg_attver=167994432);
ALTER TABLE ONLY public.jobs ALTER COLUMN created_at SET (pg_attver=167994432);


--
-- Name: jobs_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.jobs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: jobs_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.jobs_id_seq OWNED BY public.jobs.id;


--
-- Name: lesson_progresses; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.lesson_progresses (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    lesson_id bigint NOT NULL,
    progress smallint DEFAULT '0'::smallint NOT NULL,
    last_viewed_at timestamp(0) without time zone,
    completed_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);
ALTER TABLE ONLY public.lesson_progresses ALTER COLUMN id SET (pg_attver=168288104);
ALTER TABLE ONLY public.lesson_progresses ALTER COLUMN user_id SET (pg_attver=168288104);
ALTER TABLE ONLY public.lesson_progresses ALTER COLUMN lesson_id SET (pg_attver=168288104);
ALTER TABLE ONLY public.lesson_progresses ALTER COLUMN progress SET (pg_attver=168288104);
ALTER TABLE ONLY public.lesson_progresses ALTER COLUMN last_viewed_at SET (pg_attver=168288104);
ALTER TABLE ONLY public.lesson_progresses ALTER COLUMN completed_at SET (pg_attver=168288104);
ALTER TABLE ONLY public.lesson_progresses ALTER COLUMN created_at SET (pg_attver=168288104);
ALTER TABLE ONLY public.lesson_progresses ALTER COLUMN updated_at SET (pg_attver=168288104);


--
-- Name: lesson_progresses_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.lesson_progresses_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: lesson_progresses_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.lesson_progresses_id_seq OWNED BY public.lesson_progresses.id;


--
-- Name: lessons; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.lessons (
    id bigint NOT NULL,
    topic_id bigint NOT NULL,
    title character varying(150) NOT NULL,
    summary text,
    key_terms json,
    examples json,
    study_notes text,
    estimated_minutes smallint DEFAULT '10'::smallint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);
ALTER TABLE ONLY public.lessons ALTER COLUMN id SET (pg_attver=168249080);
ALTER TABLE ONLY public.lessons ALTER COLUMN topic_id SET (pg_attver=168249080);
ALTER TABLE ONLY public.lessons ALTER COLUMN title SET (pg_attver=168249080);
ALTER TABLE ONLY public.lessons ALTER COLUMN summary SET (pg_attver=168249080);
ALTER TABLE ONLY public.lessons ALTER COLUMN key_terms SET (pg_attver=168249080);
ALTER TABLE ONLY public.lessons ALTER COLUMN examples SET (pg_attver=168249080);
ALTER TABLE ONLY public.lessons ALTER COLUMN study_notes SET (pg_attver=168249080);
ALTER TABLE ONLY public.lessons ALTER COLUMN estimated_minutes SET (pg_attver=168249080);
ALTER TABLE ONLY public.lessons ALTER COLUMN created_at SET (pg_attver=168249080);
ALTER TABLE ONLY public.lessons ALTER COLUMN updated_at SET (pg_attver=168249080);


--
-- Name: lessons_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.lessons_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: lessons_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.lessons_id_seq OWNED BY public.lessons.id;


--
-- Name: migrations; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.migrations (
    id integer NOT NULL,
    migration character varying(255) NOT NULL,
    batch integer NOT NULL
);
ALTER TABLE ONLY public.migrations ALTER COLUMN id SET (pg_attver=167815968);
ALTER TABLE ONLY public.migrations ALTER COLUMN migration SET (pg_attver=167815968);
ALTER TABLE ONLY public.migrations ALTER COLUMN batch SET (pg_attver=167815968);


--
-- Name: migrations_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.migrations_id_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: migrations_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.migrations_id_seq OWNED BY public.migrations.id;


--
-- Name: password_reset_tokens; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.password_reset_tokens (
    email character varying(255) NOT NULL,
    token character varying(255) NOT NULL,
    created_at timestamp(0) without time zone
);
ALTER TABLE ONLY public.password_reset_tokens ALTER COLUMN email SET (pg_attver=167893960);
ALTER TABLE ONLY public.password_reset_tokens ALTER COLUMN token SET (pg_attver=167893960);
ALTER TABLE ONLY public.password_reset_tokens ALTER COLUMN created_at SET (pg_attver=167893960);


--
-- Name: question_bookmarks; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.question_bookmarks (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    question_id bigint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);
ALTER TABLE ONLY public.question_bookmarks ALTER COLUMN id SET (pg_attver=168577712);
ALTER TABLE ONLY public.question_bookmarks ALTER COLUMN user_id SET (pg_attver=168577712);
ALTER TABLE ONLY public.question_bookmarks ALTER COLUMN question_id SET (pg_attver=168577712);
ALTER TABLE ONLY public.question_bookmarks ALTER COLUMN created_at SET (pg_attver=168577712);
ALTER TABLE ONLY public.question_bookmarks ALTER COLUMN updated_at SET (pg_attver=168577712);


--
-- Name: question_bookmarks_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.question_bookmarks_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: question_bookmarks_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.question_bookmarks_id_seq OWNED BY public.question_bookmarks.id;


--
-- Name: question_reports; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.question_reports (
    id bigint NOT NULL,
    question_id bigint NOT NULL,
    user_id bigint,
    reason character varying(30) NOT NULL,
    details text,
    status character varying(20) DEFAULT 'open'::character varying NOT NULL,
    resolution_note text,
    resolved_by bigint,
    resolved_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);
ALTER TABLE ONLY public.question_reports ALTER COLUMN id SET (pg_attver=168651320);
ALTER TABLE ONLY public.question_reports ALTER COLUMN question_id SET (pg_attver=168651320);
ALTER TABLE ONLY public.question_reports ALTER COLUMN user_id SET (pg_attver=168651320);
ALTER TABLE ONLY public.question_reports ALTER COLUMN reason SET (pg_attver=168651320);
ALTER TABLE ONLY public.question_reports ALTER COLUMN details SET (pg_attver=168651320);
ALTER TABLE ONLY public.question_reports ALTER COLUMN status SET (pg_attver=168651320);
ALTER TABLE ONLY public.question_reports ALTER COLUMN resolution_note SET (pg_attver=168651320);
ALTER TABLE ONLY public.question_reports ALTER COLUMN resolved_by SET (pg_attver=168651320);
ALTER TABLE ONLY public.question_reports ALTER COLUMN resolved_at SET (pg_attver=168651320);
ALTER TABLE ONLY public.question_reports ALTER COLUMN created_at SET (pg_attver=168651320);
ALTER TABLE ONLY public.question_reports ALTER COLUMN updated_at SET (pg_attver=168651320);


--
-- Name: question_reports_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.question_reports_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: question_reports_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.question_reports_id_seq OWNED BY public.question_reports.id;


--
-- Name: questions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.questions (
    id bigint NOT NULL,
    topic_id bigint,
    prompt text NOT NULL,
    options json NOT NULL,
    correct_option smallint NOT NULL,
    explanation text,
    sort_order smallint DEFAULT '0'::smallint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    status character varying(20) DEFAULT 'published'::character varying NOT NULL,
    reference text,
    source character varying(150),
    reviewed_by bigint,
    verified_at timestamp(0) without time zone
);
ALTER TABLE ONLY public.questions ALTER COLUMN id SET (pg_attver=168440504);
ALTER TABLE ONLY public.questions ALTER COLUMN topic_id SET (pg_attver=168440504);
ALTER TABLE ONLY public.questions ALTER COLUMN prompt SET (pg_attver=168440504);
ALTER TABLE ONLY public.questions ALTER COLUMN options SET (pg_attver=168440504);
ALTER TABLE ONLY public.questions ALTER COLUMN correct_option SET (pg_attver=168440504);
ALTER TABLE ONLY public.questions ALTER COLUMN explanation SET (pg_attver=168440504);
ALTER TABLE ONLY public.questions ALTER COLUMN sort_order SET (pg_attver=168440504);
ALTER TABLE ONLY public.questions ALTER COLUMN created_at SET (pg_attver=168440504);
ALTER TABLE ONLY public.questions ALTER COLUMN updated_at SET (pg_attver=168440504);
ALTER TABLE ONLY public.questions ALTER COLUMN status SET (pg_attver=168625408);
ALTER TABLE ONLY public.questions ALTER COLUMN reference SET (pg_attver=168631880);
ALTER TABLE ONLY public.questions ALTER COLUMN source SET (pg_attver=168632648);
ALTER TABLE ONLY public.questions ALTER COLUMN reviewed_by SET (pg_attver=168633392);
ALTER TABLE ONLY public.questions ALTER COLUMN verified_at SET (pg_attver=168640056);


--
-- Name: questions_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.questions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: questions_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.questions_id_seq OWNED BY public.questions.id;


--
-- Name: quiz_attempt_answers; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.quiz_attempt_answers (
    id bigint NOT NULL,
    quiz_attempt_id bigint NOT NULL,
    question_id bigint NOT NULL,
    "position" smallint DEFAULT '0'::smallint NOT NULL,
    selected_option smallint,
    is_correct boolean,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);
ALTER TABLE ONLY public.quiz_attempt_answers ALTER COLUMN id SET (pg_attver=168535688);
ALTER TABLE ONLY public.quiz_attempt_answers ALTER COLUMN quiz_attempt_id SET (pg_attver=168535688);
ALTER TABLE ONLY public.quiz_attempt_answers ALTER COLUMN question_id SET (pg_attver=168535688);
ALTER TABLE ONLY public.quiz_attempt_answers ALTER COLUMN "position" SET (pg_attver=168535688);
ALTER TABLE ONLY public.quiz_attempt_answers ALTER COLUMN selected_option SET (pg_attver=168535688);
ALTER TABLE ONLY public.quiz_attempt_answers ALTER COLUMN is_correct SET (pg_attver=168535688);
ALTER TABLE ONLY public.quiz_attempt_answers ALTER COLUMN created_at SET (pg_attver=168535688);
ALTER TABLE ONLY public.quiz_attempt_answers ALTER COLUMN updated_at SET (pg_attver=168535688);


--
-- Name: quiz_attempt_answers_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.quiz_attempt_answers_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: quiz_attempt_answers_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.quiz_attempt_answers_id_seq OWNED BY public.quiz_attempt_answers.id;


--
-- Name: quiz_attempts; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.quiz_attempts (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    quiz_id bigint NOT NULL,
    total_items smallint NOT NULL,
    answered_items smallint DEFAULT '0'::smallint NOT NULL,
    score smallint DEFAULT '0'::smallint NOT NULL,
    started_at timestamp(0) without time zone NOT NULL,
    completed_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    time_limit_minutes smallint
);
ALTER TABLE ONLY public.quiz_attempts ALTER COLUMN id SET (pg_attver=168368016);
ALTER TABLE ONLY public.quiz_attempts ALTER COLUMN user_id SET (pg_attver=168368016);
ALTER TABLE ONLY public.quiz_attempts ALTER COLUMN quiz_id SET (pg_attver=168368016);
ALTER TABLE ONLY public.quiz_attempts ALTER COLUMN total_items SET (pg_attver=168368016);
ALTER TABLE ONLY public.quiz_attempts ALTER COLUMN answered_items SET (pg_attver=168368016);
ALTER TABLE ONLY public.quiz_attempts ALTER COLUMN score SET (pg_attver=168368016);
ALTER TABLE ONLY public.quiz_attempts ALTER COLUMN started_at SET (pg_attver=168368016);
ALTER TABLE ONLY public.quiz_attempts ALTER COLUMN completed_at SET (pg_attver=168368016);
ALTER TABLE ONLY public.quiz_attempts ALTER COLUMN created_at SET (pg_attver=168368016);
ALTER TABLE ONLY public.quiz_attempts ALTER COLUMN updated_at SET (pg_attver=168368016);
ALTER TABLE ONLY public.quiz_attempts ALTER COLUMN time_limit_minutes SET (pg_attver=168617728);


--
-- Name: quiz_attempts_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.quiz_attempts_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: quiz_attempts_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.quiz_attempts_id_seq OWNED BY public.quiz_attempts.id;


--
-- Name: quizzes; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.quizzes (
    id bigint NOT NULL,
    topic_id bigint,
    type character varying(20) DEFAULT 'practice'::character varying NOT NULL,
    title character varying(150) NOT NULL,
    item_count smallint NOT NULL,
    time_limit_minutes smallint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);
ALTER TABLE ONLY public.quizzes ALTER COLUMN id SET (pg_attver=168337208);
ALTER TABLE ONLY public.quizzes ALTER COLUMN topic_id SET (pg_attver=168337208);
ALTER TABLE ONLY public.quizzes ALTER COLUMN type SET (pg_attver=168337208);
ALTER TABLE ONLY public.quizzes ALTER COLUMN title SET (pg_attver=168337208);
ALTER TABLE ONLY public.quizzes ALTER COLUMN item_count SET (pg_attver=168337208);
ALTER TABLE ONLY public.quizzes ALTER COLUMN time_limit_minutes SET (pg_attver=168337208);
ALTER TABLE ONLY public.quizzes ALTER COLUMN created_at SET (pg_attver=168337208);
ALTER TABLE ONLY public.quizzes ALTER COLUMN updated_at SET (pg_attver=168337208);


--
-- Name: quizzes_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.quizzes_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: quizzes_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.quizzes_id_seq OWNED BY public.quizzes.id;


--
-- Name: sessions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.sessions (
    id character varying(255) NOT NULL,
    user_id bigint,
    ip_address character varying(45),
    user_agent text,
    payload text NOT NULL,
    last_activity integer NOT NULL
);
ALTER TABLE ONLY public.sessions ALTER COLUMN id SET (pg_attver=167912352);
ALTER TABLE ONLY public.sessions ALTER COLUMN user_id SET (pg_attver=167912352);
ALTER TABLE ONLY public.sessions ALTER COLUMN ip_address SET (pg_attver=167912352);
ALTER TABLE ONLY public.sessions ALTER COLUMN user_agent SET (pg_attver=167912352);
ALTER TABLE ONLY public.sessions ALTER COLUMN payload SET (pg_attver=167912352);
ALTER TABLE ONLY public.sessions ALTER COLUMN last_activity SET (pg_attver=167912352);


--
-- Name: settings; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.settings (
    id bigint NOT NULL,
    key character varying(100) NOT NULL,
    value text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);
ALTER TABLE ONLY public.settings ALTER COLUMN id SET (pg_attver=168702608);
ALTER TABLE ONLY public.settings ALTER COLUMN key SET (pg_attver=168702608);
ALTER TABLE ONLY public.settings ALTER COLUMN value SET (pg_attver=168702608);
ALTER TABLE ONLY public.settings ALTER COLUMN created_at SET (pg_attver=168702608);
ALTER TABLE ONLY public.settings ALTER COLUMN updated_at SET (pg_attver=168702608);


--
-- Name: settings_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.settings_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: settings_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.settings_id_seq OWNED BY public.settings.id;


--
-- Name: study_goals; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.study_goals (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    title character varying(150) NOT NULL,
    type character varying(20) NOT NULL,
    target_date date NOT NULL,
    target_time time(0) without time zone,
    target_items smallint,
    completed_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);
ALTER TABLE ONLY public.study_goals ALTER COLUMN id SET (pg_attver=168409632);
ALTER TABLE ONLY public.study_goals ALTER COLUMN user_id SET (pg_attver=168409632);
ALTER TABLE ONLY public.study_goals ALTER COLUMN title SET (pg_attver=168409632);
ALTER TABLE ONLY public.study_goals ALTER COLUMN type SET (pg_attver=168409632);
ALTER TABLE ONLY public.study_goals ALTER COLUMN target_date SET (pg_attver=168409632);
ALTER TABLE ONLY public.study_goals ALTER COLUMN target_time SET (pg_attver=168409632);
ALTER TABLE ONLY public.study_goals ALTER COLUMN target_items SET (pg_attver=168409632);
ALTER TABLE ONLY public.study_goals ALTER COLUMN completed_at SET (pg_attver=168409632);
ALTER TABLE ONLY public.study_goals ALTER COLUMN created_at SET (pg_attver=168409632);
ALTER TABLE ONLY public.study_goals ALTER COLUMN updated_at SET (pg_attver=168409632);


--
-- Name: study_goals_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.study_goals_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: study_goals_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.study_goals_id_seq OWNED BY public.study_goals.id;


--
-- Name: subjects; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.subjects (
    id bigint NOT NULL,
    area character varying(20) NOT NULL,
    name character varying(120) NOT NULL,
    sort_order smallint DEFAULT '0'::smallint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);
ALTER TABLE ONLY public.subjects ALTER COLUMN id SET (pg_attver=168123616);
ALTER TABLE ONLY public.subjects ALTER COLUMN area SET (pg_attver=168123616);
ALTER TABLE ONLY public.subjects ALTER COLUMN name SET (pg_attver=168123616);
ALTER TABLE ONLY public.subjects ALTER COLUMN sort_order SET (pg_attver=168123616);
ALTER TABLE ONLY public.subjects ALTER COLUMN created_at SET (pg_attver=168123616);
ALTER TABLE ONLY public.subjects ALTER COLUMN updated_at SET (pg_attver=168123616);


--
-- Name: subjects_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.subjects_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: subjects_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.subjects_id_seq OWNED BY public.subjects.id;


--
-- Name: topics; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.topics (
    id bigint NOT NULL,
    subject_id bigint NOT NULL,
    name character varying(120) NOT NULL,
    sort_order smallint DEFAULT '0'::smallint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);
ALTER TABLE ONLY public.topics ALTER COLUMN id SET (pg_attver=168183464);
ALTER TABLE ONLY public.topics ALTER COLUMN subject_id SET (pg_attver=168183464);
ALTER TABLE ONLY public.topics ALTER COLUMN name SET (pg_attver=168183464);
ALTER TABLE ONLY public.topics ALTER COLUMN sort_order SET (pg_attver=168183464);
ALTER TABLE ONLY public.topics ALTER COLUMN created_at SET (pg_attver=168183464);
ALTER TABLE ONLY public.topics ALTER COLUMN updated_at SET (pg_attver=168183464);


--
-- Name: topics_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.topics_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: topics_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.topics_id_seq OWNED BY public.topics.id;


--
-- Name: users; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.users (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    email character varying(255) NOT NULL,
    email_verified_at timestamp(0) without time zone,
    password character varying(255) NOT NULL,
    remember_token character varying(100),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    exam_type character varying(20),
    specialization character varying(50),
    daily_target_items smallint DEFAULT '50'::smallint NOT NULL,
    practice_time_limit_minutes smallint,
    default_landing_page character varying(20) DEFAULT 'dashboard'::character varying NOT NULL,
    role character varying(20) DEFAULT 'student'::character varying NOT NULL,
    suspended_at timestamp(0) without time zone
);
ALTER TABLE ONLY public.users ALTER COLUMN id SET (pg_attver=167863520);
ALTER TABLE ONLY public.users ALTER COLUMN name SET (pg_attver=167863520);
ALTER TABLE ONLY public.users ALTER COLUMN email SET (pg_attver=167863520);
ALTER TABLE ONLY public.users ALTER COLUMN email_verified_at SET (pg_attver=167863520);
ALTER TABLE ONLY public.users ALTER COLUMN password SET (pg_attver=167863520);
ALTER TABLE ONLY public.users ALTER COLUMN remember_token SET (pg_attver=167863520);
ALTER TABLE ONLY public.users ALTER COLUMN created_at SET (pg_attver=167863520);
ALTER TABLE ONLY public.users ALTER COLUMN updated_at SET (pg_attver=167863520);
ALTER TABLE ONLY public.users ALTER COLUMN exam_type SET (pg_attver=168114088);
ALTER TABLE ONLY public.users ALTER COLUMN specialization SET (pg_attver=168115320);
ALTER TABLE ONLY public.users ALTER COLUMN daily_target_items SET (pg_attver=168606072);
ALTER TABLE ONLY public.users ALTER COLUMN practice_time_limit_minutes SET (pg_attver=168613504);
ALTER TABLE ONLY public.users ALTER COLUMN default_landing_page SET (pg_attver=168614264);
ALTER TABLE ONLY public.users ALTER COLUMN role SET (pg_attver=168618968);
ALTER TABLE ONLY public.users ALTER COLUMN suspended_at SET (pg_attver=168621576);


--
-- Name: users_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.users_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: users_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.users_id_seq OWNED BY public.users.id;


--
-- Name: audit_logs id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.audit_logs ALTER COLUMN id SET DEFAULT nextval('public.audit_logs_id_seq'::regclass);


--
-- Name: failed_jobs id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.failed_jobs ALTER COLUMN id SET DEFAULT nextval('public.failed_jobs_id_seq'::regclass);


--
-- Name: feedbacks id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.feedbacks ALTER COLUMN id SET DEFAULT nextval('public.feedbacks_id_seq'::regclass);


--
-- Name: jobs id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.jobs ALTER COLUMN id SET DEFAULT nextval('public.jobs_id_seq'::regclass);


--
-- Name: lesson_progresses id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lesson_progresses ALTER COLUMN id SET DEFAULT nextval('public.lesson_progresses_id_seq'::regclass);


--
-- Name: lessons id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lessons ALTER COLUMN id SET DEFAULT nextval('public.lessons_id_seq'::regclass);


--
-- Name: migrations id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.migrations ALTER COLUMN id SET DEFAULT nextval('public.migrations_id_seq'::regclass);


--
-- Name: question_bookmarks id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.question_bookmarks ALTER COLUMN id SET DEFAULT nextval('public.question_bookmarks_id_seq'::regclass);


--
-- Name: question_reports id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.question_reports ALTER COLUMN id SET DEFAULT nextval('public.question_reports_id_seq'::regclass);


--
-- Name: questions id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.questions ALTER COLUMN id SET DEFAULT nextval('public.questions_id_seq'::regclass);


--
-- Name: quiz_attempt_answers id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.quiz_attempt_answers ALTER COLUMN id SET DEFAULT nextval('public.quiz_attempt_answers_id_seq'::regclass);


--
-- Name: quiz_attempts id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.quiz_attempts ALTER COLUMN id SET DEFAULT nextval('public.quiz_attempts_id_seq'::regclass);


--
-- Name: quizzes id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.quizzes ALTER COLUMN id SET DEFAULT nextval('public.quizzes_id_seq'::regclass);


--
-- Name: settings id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.settings ALTER COLUMN id SET DEFAULT nextval('public.settings_id_seq'::regclass);


--
-- Name: study_goals id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.study_goals ALTER COLUMN id SET DEFAULT nextval('public.study_goals_id_seq'::regclass);


--
-- Name: subjects id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subjects ALTER COLUMN id SET DEFAULT nextval('public.subjects_id_seq'::regclass);


--
-- Name: topics id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.topics ALTER COLUMN id SET DEFAULT nextval('public.topics_id_seq'::regclass);


--
-- Name: users id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users ALTER COLUMN id SET DEFAULT nextval('public.users_id_seq'::regclass);


--
-- Name: audit_logs audit_logs_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.audit_logs
    ADD CONSTRAINT audit_logs_pkey PRIMARY KEY (id);


--
-- Name: cache_locks cache_locks_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.cache_locks
    ADD CONSTRAINT cache_locks_pkey PRIMARY KEY (key);


--
-- Name: cache cache_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.cache
    ADD CONSTRAINT cache_pkey PRIMARY KEY (key);


--
-- Name: failed_jobs failed_jobs_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.failed_jobs
    ADD CONSTRAINT failed_jobs_pkey PRIMARY KEY (id);


--
-- Name: failed_jobs failed_jobs_uuid_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.failed_jobs
    ADD CONSTRAINT failed_jobs_uuid_unique UNIQUE (uuid);


--
-- Name: feedbacks feedbacks_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.feedbacks
    ADD CONSTRAINT feedbacks_pkey PRIMARY KEY (id);


--
-- Name: job_batches job_batches_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.job_batches
    ADD CONSTRAINT job_batches_pkey PRIMARY KEY (id);


--
-- Name: jobs jobs_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.jobs
    ADD CONSTRAINT jobs_pkey PRIMARY KEY (id);


--
-- Name: lesson_progresses lesson_progresses_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lesson_progresses
    ADD CONSTRAINT lesson_progresses_pkey PRIMARY KEY (id);


--
-- Name: lesson_progresses lesson_progresses_user_id_lesson_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lesson_progresses
    ADD CONSTRAINT lesson_progresses_user_id_lesson_id_unique UNIQUE (user_id, lesson_id);


--
-- Name: lessons lessons_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lessons
    ADD CONSTRAINT lessons_pkey PRIMARY KEY (id);


--
-- Name: migrations migrations_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.migrations
    ADD CONSTRAINT migrations_pkey PRIMARY KEY (id);


--
-- Name: password_reset_tokens password_reset_tokens_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.password_reset_tokens
    ADD CONSTRAINT password_reset_tokens_pkey PRIMARY KEY (email);


--
-- Name: question_bookmarks question_bookmarks_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.question_bookmarks
    ADD CONSTRAINT question_bookmarks_pkey PRIMARY KEY (id);


--
-- Name: question_bookmarks question_bookmarks_user_id_question_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.question_bookmarks
    ADD CONSTRAINT question_bookmarks_user_id_question_id_unique UNIQUE (user_id, question_id);


--
-- Name: question_reports question_reports_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.question_reports
    ADD CONSTRAINT question_reports_pkey PRIMARY KEY (id);


--
-- Name: questions questions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.questions
    ADD CONSTRAINT questions_pkey PRIMARY KEY (id);


--
-- Name: quiz_attempt_answers quiz_attempt_answers_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.quiz_attempt_answers
    ADD CONSTRAINT quiz_attempt_answers_pkey PRIMARY KEY (id);


--
-- Name: quiz_attempt_answers quiz_attempt_answers_quiz_attempt_id_question_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.quiz_attempt_answers
    ADD CONSTRAINT quiz_attempt_answers_quiz_attempt_id_question_id_unique UNIQUE (quiz_attempt_id, question_id);


--
-- Name: quiz_attempts quiz_attempts_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.quiz_attempts
    ADD CONSTRAINT quiz_attempts_pkey PRIMARY KEY (id);


--
-- Name: quizzes quizzes_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.quizzes
    ADD CONSTRAINT quizzes_pkey PRIMARY KEY (id);


--
-- Name: sessions sessions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.sessions
    ADD CONSTRAINT sessions_pkey PRIMARY KEY (id);


--
-- Name: settings settings_key_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.settings
    ADD CONSTRAINT settings_key_unique UNIQUE (key);


--
-- Name: settings settings_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.settings
    ADD CONSTRAINT settings_pkey PRIMARY KEY (id);


--
-- Name: study_goals study_goals_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.study_goals
    ADD CONSTRAINT study_goals_pkey PRIMARY KEY (id);


--
-- Name: subjects subjects_area_name_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subjects
    ADD CONSTRAINT subjects_area_name_unique UNIQUE (area, name);


--
-- Name: subjects subjects_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subjects
    ADD CONSTRAINT subjects_pkey PRIMARY KEY (id);


--
-- Name: topics topics_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.topics
    ADD CONSTRAINT topics_pkey PRIMARY KEY (id);


--
-- Name: topics topics_subject_id_name_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.topics
    ADD CONSTRAINT topics_subject_id_name_unique UNIQUE (subject_id, name);


--
-- Name: users users_email_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_email_unique UNIQUE (email);


--
-- Name: users users_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_pkey PRIMARY KEY (id);


--
-- Name: audit_logs_event_type_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX audit_logs_event_type_index ON public.audit_logs USING btree (event_type);


--
-- Name: cache_expiration_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX cache_expiration_index ON public.cache USING btree (expiration);


--
-- Name: cache_locks_expiration_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX cache_locks_expiration_index ON public.cache_locks USING btree (expiration);


--
-- Name: idx_attempt_results; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_attempt_results ON public.quiz_attempt_answers USING btree (quiz_attempt_id, is_correct);


--
-- Name: jobs_queue_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX jobs_queue_index ON public.jobs USING btree (queue);


--
-- Name: question_reports_status_created_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX question_reports_status_created_at_index ON public.question_reports USING btree (status, created_at);


--
-- Name: questions_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX questions_status_index ON public.questions USING btree (status);


--
-- Name: questions_topic_id_sort_order_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX questions_topic_id_sort_order_index ON public.questions USING btree (topic_id, sort_order);


--
-- Name: quiz_attempt_answers_quiz_attempt_id_position_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX quiz_attempt_answers_quiz_attempt_id_position_index ON public.quiz_attempt_answers USING btree (quiz_attempt_id, "position");


--
-- Name: quiz_attempts_user_id_completed_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX quiz_attempts_user_id_completed_at_index ON public.quiz_attempts USING btree (user_id, completed_at);


--
-- Name: quizzes_type_topic_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX quizzes_type_topic_id_index ON public.quizzes USING btree (type, topic_id);


--
-- Name: sessions_last_activity_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX sessions_last_activity_index ON public.sessions USING btree (last_activity);


--
-- Name: sessions_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX sessions_user_id_index ON public.sessions USING btree (user_id);


--
-- Name: study_goals_user_id_target_date_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX study_goals_user_id_target_date_index ON public.study_goals USING btree (user_id, target_date);


--
-- Name: subjects_area_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX subjects_area_index ON public.subjects USING btree (area);


--
-- Name: users_role_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX users_role_index ON public.users USING btree (role);


--
-- Name: questions trg_question_verified; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER trg_question_verified AFTER UPDATE ON public.questions FOR EACH ROW EXECUTE FUNCTION public.log_question_verification();


--
-- Name: lesson_progresses lesson_progresses_lesson_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lesson_progresses
    ADD CONSTRAINT lesson_progresses_lesson_id_foreign FOREIGN KEY (lesson_id) REFERENCES public.lessons(id) ON DELETE CASCADE;


--
-- Name: lesson_progresses lesson_progresses_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lesson_progresses
    ADD CONSTRAINT lesson_progresses_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: lessons lessons_topic_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lessons
    ADD CONSTRAINT lessons_topic_id_foreign FOREIGN KEY (topic_id) REFERENCES public.topics(id) ON DELETE CASCADE;


--
-- Name: question_bookmarks question_bookmarks_question_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.question_bookmarks
    ADD CONSTRAINT question_bookmarks_question_id_foreign FOREIGN KEY (question_id) REFERENCES public.questions(id) ON DELETE CASCADE;


--
-- Name: question_bookmarks question_bookmarks_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.question_bookmarks
    ADD CONSTRAINT question_bookmarks_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: question_reports question_reports_question_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.question_reports
    ADD CONSTRAINT question_reports_question_id_foreign FOREIGN KEY (question_id) REFERENCES public.questions(id) ON DELETE CASCADE;


--
-- Name: question_reports question_reports_resolved_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.question_reports
    ADD CONSTRAINT question_reports_resolved_by_foreign FOREIGN KEY (resolved_by) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: question_reports question_reports_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.question_reports
    ADD CONSTRAINT question_reports_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: questions questions_reviewed_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.questions
    ADD CONSTRAINT questions_reviewed_by_foreign FOREIGN KEY (reviewed_by) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: questions questions_topic_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.questions
    ADD CONSTRAINT questions_topic_id_foreign FOREIGN KEY (topic_id) REFERENCES public.topics(id) ON DELETE CASCADE;


--
-- Name: quiz_attempt_answers quiz_attempt_answers_question_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.quiz_attempt_answers
    ADD CONSTRAINT quiz_attempt_answers_question_id_foreign FOREIGN KEY (question_id) REFERENCES public.questions(id) ON DELETE CASCADE;


--
-- Name: quiz_attempt_answers quiz_attempt_answers_quiz_attempt_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.quiz_attempt_answers
    ADD CONSTRAINT quiz_attempt_answers_quiz_attempt_id_foreign FOREIGN KEY (quiz_attempt_id) REFERENCES public.quiz_attempts(id) ON DELETE CASCADE;


--
-- Name: quiz_attempts quiz_attempts_quiz_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.quiz_attempts
    ADD CONSTRAINT quiz_attempts_quiz_id_foreign FOREIGN KEY (quiz_id) REFERENCES public.quizzes(id) ON DELETE CASCADE;


--
-- Name: quiz_attempts quiz_attempts_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.quiz_attempts
    ADD CONSTRAINT quiz_attempts_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: quizzes quizzes_topic_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.quizzes
    ADD CONSTRAINT quizzes_topic_id_foreign FOREIGN KEY (topic_id) REFERENCES public.topics(id) ON DELETE CASCADE;


--
-- Name: study_goals study_goals_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.study_goals
    ADD CONSTRAINT study_goals_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: topics topics_subject_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.topics
    ADD CONSTRAINT topics_subject_id_foreign FOREIGN KEY (subject_id) REFERENCES public.subjects(id) ON DELETE CASCADE;


--
-- Name: audit_logs admins_can_view_audit_logs; Type: POLICY; Schema: public; Owner: -
--

CREATE POLICY admins_can_view_audit_logs ON public.audit_logs FOR SELECT USING ((current_setting('app.user_role'::text, true) = 'admin'::text));


--
-- Name: feedbacks admins_can_view_feedback; Type: POLICY; Schema: public; Owner: -
--

CREATE POLICY admins_can_view_feedback ON public.feedbacks FOR SELECT USING ((current_setting('app.user_role'::text, true) = 'admin'::text));


--
-- Name: quiz_attempts admins_manage_all_attempts; Type: POLICY; Schema: public; Owner: -
--

CREATE POLICY admins_manage_all_attempts ON public.quiz_attempts USING ((current_setting('app.user_role'::text, true) = 'admin'::text)) WITH CHECK ((current_setting('app.user_role'::text, true) = 'admin'::text));


--
-- Name: feedbacks anyone_can_submit_feedback; Type: POLICY; Schema: public; Owner: -
--

CREATE POLICY anyone_can_submit_feedback ON public.feedbacks FOR INSERT WITH CHECK (true);


--
-- Name: audit_logs; Type: ROW SECURITY; Schema: public; Owner: -
--

ALTER TABLE public.audit_logs ENABLE ROW LEVEL SECURITY;

--
-- Name: feedbacks; Type: ROW SECURITY; Schema: public; Owner: -
--

ALTER TABLE public.feedbacks ENABLE ROW LEVEL SECURITY;

--
-- Name: quiz_attempts; Type: ROW SECURITY; Schema: public; Owner: -
--

ALTER TABLE public.quiz_attempts ENABLE ROW LEVEL SECURITY;

--
-- Name: quiz_attempts students_view_own_attempts; Type: POLICY; Schema: public; Owner: -
--

CREATE POLICY students_view_own_attempts ON public.quiz_attempts FOR SELECT USING (((user_id)::text = COALESCE(current_setting('app.user_id'::text, true), '0'::text)));


--
-- PostgreSQL database dump complete
--

\unrestrict QHJFEUAmoHj8sBQ4CNNIBiMlToLAyfr2J6IEIv6OIKYDCviejjRtaANgCmZMQC8


import helmet from 'helmet';
import express from 'express';
import xss from 'xss-clean';
import compression from 'compression';
import cors from 'cors';
import httpStatus from 'http-status';
import ApiError from './utils/ApiError';
import morgan from './config/morgan';
import { errorConverter, errorHandler } from './middlewares/error';
import config from './config/config';
import routes from './routes/v1';

const app = express();

if (config.env !== 'test') {
	app.use(morgan.successHandler);
	app.use(morgan.errorHandler);
}

app.use( helmet() );
app.use( express.json() );
app.use( express.urlencoded( { extended: true } ) );
app.use( xss() );
app.use( compression() );
app.use( cors() );
app.options( '*', cors() );

app.use('/cloud-apps/v1', routes);

app.use( ( req, res, next ) => {
	next( new ApiError( httpStatus.NOT_FOUND, 'Not found' ) );
} );

app.use(errorConverter);
app.use(errorHandler);

export default app;
